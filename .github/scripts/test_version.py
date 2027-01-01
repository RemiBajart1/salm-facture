import unittest

from version import derniere_production, notes, numero_rc, version_suivante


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


if __name__ == "__main__":
    unittest.main()
