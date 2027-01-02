import unittest

from version import (SANS_CHANGEMENT_VISIBLE, derniere_production, en_bref, historique, lignes_section, notes,
                     numero_rc, version_suivante)


def pr(numero, titre, corps=""):
    return {"number": numero, "title": titre, "body": corps}


class VersionTest(unittest.TestCase):
    def test_premiere_version(self):
        self.assertEqual((1, 0, 0), version_suivante(None, [], 0))
        self.assertEqual("Première version.\n", notes(None, []))

    def test_reference_ignore_les_pre_versions_et_trie_par_nombre(self):
        self.assertEqual((1, 10, 0), derniere_production(["v1.9.0", "v1.10.0", "v2.0.0-rc.1"]))
        self.assertIsNone(derniere_production(["v1.0.0-rc.1"]))

    def test_increments(self):
        cas = [
            ([pr(1, "fix(a): x"), pr(2, "docs: y")], (1, 2, 4)),
            ([pr(1, "fix(a): x"), pr(2, "feat(b): y")], (1, 3, 0)),
            ([pr(1, "feat(api)!: y")], (2, 0, 0)),
            ([pr(1, "fix: y", "texte\nBREAKING CHANGE: z")], (2, 0, 0)),
            ([pr(1, "titre libre")], (1, 2, 4)),
            ([], (1, 2, 4)),
        ]
        for prs, attendue in cas:
            with self.subTest(prs=prs):
                self.assertEqual(attendue, version_suivante((1, 2, 3), prs, 1))

    def test_aucun_commit_garde_la_version(self):
        self.assertEqual((1, 2, 3), version_suivante((1, 2, 3), [], 0))

    def test_numero_de_pre_version(self):
        self.assertEqual(1, numero_rc("1.1.0", ["v1.0.0"]))
        self.assertEqual(11, numero_rc("1.1.0", ["v1.1.0-rc.2", "v1.1.0-rc.10", "v1.2.0-rc.20"]))

    def test_notes(self):
        texte = notes((1, 0, 0), [pr(5, "fix(facture): arrondi"), pr(4, "feat: export"), pr(6, "chore(ci): cache")])
        self.assertEqual(
            "## Nouveautés\n\n- export (#4)\n\n## Corrections\n\n- facture : arrondi (#5)\n\n"
            "## Autres changements\n\n- ci : cache (#6)\n",
            texte,
        )

    def test_section_d_une_description(self):
        corps = ("## Contexte\r\ntexte\r\n## Note de version\r\n<!-- consigne\r\nsur deux lignes -->\r\n"
                 "- Un écran de plus.\r\n\r\n* Un autre.\r\n## Tests\r\n- non repris")
        self.assertEqual(["Un écran de plus.", "Un autre."], lignes_section(corps, "Note de version"))
        self.assertEqual([], lignes_section(None, "Note de version"))

    def test_une_ligne_commencant_par_un_numero_n_est_pas_un_titre(self):
        corps = "## Note de version\n#42 corrigé.\nSuite."
        self.assertEqual(["#42 corrigé.", "Suite."], lignes_section(corps, "Note de version"))

    def test_un_sous_titre_ne_ferme_pas_la_section(self):
        corps = "## Note de version\n### Gardiens\n- A.\n## Tests\n- B."
        self.assertEqual(["A."], lignes_section(corps, "Note de version"))

    def test_en_bref(self):
        prs = [pr(5, "fix: b", "## Note de version\n- B."), pr(4, "feat: a", "## Note de version\nA."),
               pr(6, "chore: c")]
        self.assertEqual(["A.", "B."], en_bref((1, 0, 0), prs))
        self.assertEqual([SANS_CHANGEMENT_VISIBLE], en_bref((1, 0, 0), [pr(6, "chore: c")]))
        self.assertEqual(["Première version."], en_bref(None, []))

    def test_historique(self):
        def release(tag, corps, prerelease=False, draft=False):
            return {"tag_name": tag, "body": corps, "prerelease": prerelease, "draft": draft,
                    "published_at": "2027-01-01T10:00:00Z"}

        releases = [release("v1.9.0", "## En bref\n\n- neuf\n\n## Nouveautés\n\n- x (#1)"),
                    release("v1.10.0", "## En bref\n- dix"),
                    release("v1.11.0-rc.1", "", prerelease=True), release("v9.0.0", "", draft=True)]
        versions = historique(releases, "1.11.0", "2027-02-01", ["onze"])
        self.assertEqual(["1.11.0", "1.10.0", "1.9.0"], [v["version"] for v in versions])
        self.assertEqual({"version": "1.9.0", "date": "2027-01-01", "lignes": ["neuf"]}, versions[-1])
        sans_section = historique([release("v1.0.0", None)], "1.0.0", "2027-02-01", [])
        self.assertEqual([SANS_CHANGEMENT_VISIBLE], sans_section[0]["lignes"])
        # Redéploiement d'une version déjà publiée : ni doublon, ni texte remplacé.
        self.assertEqual(["dix"], historique(releases, "1.10.0", "2027-02-01", ["autre"])[0]["lignes"])


if __name__ == "__main__":
    unittest.main()
