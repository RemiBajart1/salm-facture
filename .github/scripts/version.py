"""Version sémantique et release notes du pipeline de déploiement.

La référence est la dernière mise en production (tag vX.Y.Z). Les pré-versions
de test (vX.Y.Z-rc.N) ne comptent pas comme référence.
"""
import json
import os
import re
import subprocess
import sys

PREMIERE_VERSION = (1, 0, 0)
TAG_PROD = re.compile(r"^v(\d+)\.(\d+)\.(\d+)$")
TITRE = re.compile(r"^(?P<type>\w+)(\((?P<scope>[^)]*)\))?(?P<cassant>!)?\s*:\s*(?P<texte>.+)$")
RUPTURE = re.compile(r"^BREAKING[ -]CHANGE:", re.MULTILINE)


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


def commande(*args):
    return subprocess.run(args, check=True, capture_output=True, text=True).stdout


def prs_fusionnees(depot, commits):
    prs = {}
    for sha in commits:
        for pr in json.loads(commande("gh", "api", f"repos/{depot}/commits/{sha}/pulls")):
            if pr["merged_at"] and pr["base"]["ref"] == "main":
                prs[pr["number"]] = pr
    return list(prs.values())


def calculer():
    tags = commande("git", "tag", "--list", "v*").split()
    precedente = derniere_production(tags)
    commits, prs = [], []
    if precedente:
        tag = "v" + ".".join(map(str, precedente))
        commits = commande("git", "rev-list", f"{tag}..HEAD").split()
        prs = prs_fusionnees(os.environ["GITHUB_REPOSITORY"], commits)
    version = ".".join(map(str, version_suivante(precedente, prs, len(commits))))
    # Rien de neuf depuis la production : on redéploie la même version, sans pré-version.
    inchangee = precedente is not None and not commits
    version_test = version if inchangee else f"{version}-rc.{numero_rc(version, tags)}"
    texte = "Aucun changement depuis la dernière mise en production.\n" if inchangee else notes(precedente, prs)

    with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as sortie:
        sortie.write(f"version={version}\nversion_test={version_test}\nnotes<<FIN_DES_NOTES\n{texte}FIN_DES_NOTES\n")
    with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as resume:
        resume.write(f"# Version {version} (test : {version_test})\n\n{texte}")


if __name__ == "__main__":
    calculer()
