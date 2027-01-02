"""Version sémantique et release notes du pipeline de déploiement.

La référence est la dernière mise en production (tag vX.Y.Z). Les pré-versions
de test (vX.Y.Z-rc.N) ne comptent pas comme référence.
"""
import datetime
import json
import os
import re
import subprocess
import sys

PREMIERE_VERSION = (1, 0, 0)
TAG_PROD = re.compile(r"^v(\d+)\.(\d+)\.(\d+)$")
TITRE = re.compile(r"^(?P<type>\w+)(\((?P<scope>[^)]*)\))?(?P<cassant>!)?\s*:\s*(?P<texte>.+)$")
RUPTURE = re.compile(r"^BREAKING[ -]CHANGE:", re.MULTILINE)
COMMENTAIRE = re.compile(r"<!--.*?-->", re.DOTALL)
SECTION_PR = "Note de version"  # dans la description d'une PR
SECTION_RELEASE = "En bref"     # dans les notes d'une release GitHub
SANS_CHANGEMENT_VISIBLE = "Améliorations techniques, sans changement visible."
SIGNATURE = "🤖 Generated with"  # mention de fin d'une PR, qui n'est pas une note


def analyser(pr):
    m = TITRE.match(pr["title"])
    return {
        "numero": pr["number"],
        "type": m["type"] if m else None,
        "scope": m["scope"] if m else None,
        "texte": m["texte"] if m else pr["title"],
        "cassant": bool(m and m["cassant"]) or bool(RUPTURE.search(pr.get("body") or "")),
    }


def derniere_production(tags):
    versions = [tuple(map(int, m.groups())) for m in map(TAG_PROD.match, tags) if m]
    return max(versions, default=None)


def version_suivante(precedente, prs, nb_commits):
    if precedente is None:
        return PREMIERE_VERSION
    majeure, mineure, correctif = precedente
    if nb_commits == 0:
        return precedente
    changements = [analyser(pr) for pr in prs]
    if any(c["cassant"] for c in changements):
        return (majeure + 1, 0, 0)
    if any(c["type"] == "feat" for c in changements):
        return (majeure, mineure + 1, 0)
    return (majeure, mineure, correctif + 1)


def numero_rc(version, tags):
    motif = re.compile(rf"^v{re.escape(version)}-rc\.(\d+)$")
    return 1 + max((int(m[1]) for m in map(motif.match, tags) if m), default=0)


def notes(precedente, prs):
    if precedente is None:
        return "Première version.\n"
    sections = {"Changements majeurs": [], "Nouveautés": [], "Corrections": [], "Autres changements": []}
    for c in sorted(map(analyser, prs), key=lambda c: c["numero"]):
        titre = ("Changements majeurs" if c["cassant"]
                 else {"feat": "Nouveautés", "fix": "Corrections"}.get(c["type"], "Autres changements"))
        prefixe = f"{c['scope']} : " if c["scope"] else ""
        sections[titre].append(f"- {prefixe}{c['texte']} (#{c['numero']})")
    blocs = [f"## {titre}\n\n" + "\n".join(lignes) for titre, lignes in sections.items() if lignes]
    return "\n\n".join(blocs) + "\n" if blocs else "Aucun changement issu d'une pull request.\n"


def lignes_section(texte, titre):
    """Lignes non vides de la section « ## titre », sans puces ni commentaires."""
    lignes, dedans = [], False
    for ligne in COMMENTAIRE.sub("", texte or "").splitlines():
        m = re.match(r"(#{1,6})\s+(.*)", ligne)
        if m and len(m[1]) <= 2:
            dedans = m[2].strip().lower() == titre.lower()
        elif dedans and not m and ligne.strip() and not ligne.startswith(SIGNATURE):  # les sous-titres ne sont pas repris
            lignes.append(re.sub(r"^\s*[-*+]\s+", "", ligne).strip())
    return lignes


def en_bref(precedente, prs):
    """Texte court affiché dans l'application, rédigé dans les descriptions de PR."""
    if precedente is None:
        return ["Première version."]
    lignes = [ligne for pr in sorted(prs, key=lambda pr: pr["number"])
              for ligne in lignes_section(pr.get("body"), SECTION_PR)]
    return lignes or [SANS_CHANGEMENT_VISIBLE]


def historique(releases, version, date, lignes):
    """Versions mises en production, la plus récente d'abord, dont celle en cours de déploiement."""
    versions = {}
    for release in releases:
        m = TAG_PROD.match(release["tag_name"])
        if m and not release["draft"] and not release["prerelease"]:
            versions[tuple(map(int, m.groups()))] = {
                "version": release["tag_name"][1:],
                "date": release["published_at"][:10],
                "lignes": lignes_section(release["body"], SECTION_RELEASE) or [SANS_CHANGEMENT_VISIBLE],
            }
    versions.setdefault(tuple(map(int, version.split("."))),
                        {"version": version, "date": date, "lignes": lignes})
    return [versions[cle] for cle in sorted(versions, reverse=True)]


def derniere_pre_version(version, tags):
    numero = numero_rc(version, tags) - 1
    return f"v{version}-rc.{numero}" if numero else None


def texte_release(reference, prs):
    """Corps d'une release : « En bref » puis le détail par pull request."""
    bref = "".join(f"- {ligne}\n" for ligne in en_bref(reference, prs))
    return f"## {SECTION_RELEASE}\n\n{bref}\n{notes(reference, prs)}"


def commande(*args):
    return subprocess.run(args, check=True, capture_output=True, text=True).stdout


def prs_fusionnees(depot, commits):
    prs = {}
    for sha in commits:
        for pr in json.loads(commande("gh", "api", f"repos/{depot}/commits/{sha}/pulls")):
            if pr["merged_at"] and pr["base"]["ref"] == "main":
                prs[pr["number"]] = pr
    return list(prs.values())


def releases_publiees(depot):
    sortie = commande("gh", "api", "--paginate", f"repos/{depot}/releases",
                      "--jq", ".[] | {tag_name, published_at, body, draft, prerelease}")
    return [json.loads(ligne) for ligne in sortie.splitlines()]


def calculer():
    depot = os.environ["GITHUB_REPOSITORY"]
    tags = commande("git", "tag", "--list", "v*").split()
    precedente = derniere_production(tags)
    commits, prs = [], []
    if precedente:
        tag = "v" + ".".join(map(str, precedente))
        commits = commande("git", "rev-list", f"{tag}..HEAD").split()
        prs = prs_fusionnees(depot, commits)
    version = ".".join(map(str, version_suivante(precedente, prs, len(commits))))
    # Rien de neuf depuis la production : on redéploie la même version, sans pré-version.
    inchangee = precedente is not None and not commits
    version_test = version if inchangee else f"{version}-rc.{numero_rc(version, tags)}"
    lignes = en_bref(precedente, prs)
    texte = texte_release(precedente, prs)
    if inchangee:
        texte = texte.replace(notes(precedente, prs), "Aucun changement depuis la dernière mise en production.\n")
    # Avant la première mise en production, une pré-version décrit ce qui a changé depuis la précédente.
    texte_test = texte
    reference_test = derniere_pre_version(version, tags)
    if precedente is None and reference_test:
        commits_test = commande("git", "rev-list", f"{reference_test}..HEAD").split()
        texte_test = texte_release(reference_test, prs_fusionnees(depot, commits_test))
    # Une seule ligne de JSON : les textes des PR ne peuvent pas refermer le bloc de sortie.
    versions = json.dumps(historique(releases_publiees(depot), version, datetime.date.today().isoformat(), lignes))

    with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as sortie:
        sortie.write(f"version={version}\nversion_test={version_test}\nhistorique={versions}\nnotes<<FIN_DES_NOTES\n{texte}FIN_DES_NOTES\n"
                     f"notes_test<<FIN_DES_NOTES\n{texte_test}FIN_DES_NOTES\n")
    with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as resume:
        resume.write(f"# Version {version} (test : {version_test})\n\n{texte}")


if __name__ == "__main__":
    calculer()
