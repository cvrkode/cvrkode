"""Prøver mod prøveserveren (proeve/server.py på port 8090)."""
import json
import unittest
import urllib.request

from cvrkode import Client, CvrkodeFejl, adresselinje, kort

ADR = "http://127.0.0.1:8090"


def sidste():
    return json.load(urllib.request.urlopen(ADR + "/_sidste"))


def antal():
    return json.load(urllib.request.urlopen(ADR + "/_antal"))["antal"]


class Proever(unittest.TestCase):
    cvr = Client("cvr_test_gyldig", ADR)

    def fejl(self, f):
        with self.assertRaises(CvrkodeFejl) as c:
            f()
        return c.exception

    def test_01_noeglen_virker(self):
        self.assertEqual(self.cvr.test_api_key(), {"user_id": "42"})
        s = sidste()
        self.assertEqual(s["accept"], "application/json")
        self.assertTrue(s["agent"].startswith("cvrkode-python/"))

    def test_02_virksomhed_og_kort(self):
        liste = self.cvr.virksomhed("DK 3645 5071")
        self.assertEqual(sidste()["felter"]["cvr_nummer"], "36455071")
        k = kort(liste[0])
        self.assertEqual(k["navn"], "Rishah ApS")
        self.assertEqual(k["adresse"], "Østerbrogade 226, 1. tv")
        self.assertEqual((k["postnummer"], k["by"], k["kommune"]), ("2100", "København Ø", "KØBENHAVN"))
        self.assertIs(k["aktiv"], True)
        self.assertIs(k["reklamebeskyttet"], False)

    def test_03_ukendt_giver_tom_liste(self):
        self.assertEqual(self.cvr.virksomhed(12345678), [])

    def test_04_ulovligt_sendes_aldrig(self):
        foer = antal()
        for f in (lambda: self.cvr.virksomhed("1234"),
                  lambda: self.cvr.virksomhed(["36455071"] * 11),
                  lambda: self.cvr.soeg(branche="620100"),
                  lambda: self.cvr.regnskab("36455071", dato="2024-02-30")):
            with self.assertRaises(ValueError):
                f()
        self.assertEqual(antal(), foer)

    def test_05_forkert_noegle(self):
        e = self.fejl(Client("cvr_forkert", ADR).test_api_key)
        self.assertEqual((e.fejlkode, e.http_status, e.er_midlertidig), ("noegle_ugyldig", 401, False))

    def test_06_ubekraeftet_mail(self):
        e = self.fejl(Client("cvr_test_mail", ADR).test_api_key)
        self.assertEqual((e.fejlkode, e.http_status), ("email_ubekraeftet", 403))

    def test_07_429_venter_og_proever_igen(self):
        self.assertEqual(Client("cvr_test_travl", ADR).test_api_key(), {"user_id": "42"})

    def test_08_429_uden_genforsoeg(self):
        travl = Client("cvr_test_travl", ADR, forsoeg_ved_429=0)
        e = None
        for _ in range(2):
            try:
                travl.test_api_key()
            except CvrkodeFejl as x:
                e = x
                break
        self.assertEqual((e.fejlkode, e.retry_after, e.er_midlertidig), ("for_mange_kald", 1, True))

    def test_09_registret_svarer_ikke(self):
        e = self.fejl(lambda: self.cvr.virksomhed("99999999"))
        self.assertEqual((e.fejlkode, e.http_status, e.er_midlertidig), ("registret_svarer_ikke", 503, True))

    def test_10_soeg(self):
        r = self.cvr.soeg(hovedbranchekoder=["620100", 620200], reklamebeskyttet=False, limit=5, pagination_token=None)
        self.assertEqual(len(r["virksomheder"]), 1)
        self.assertEqual(sidste()["felter"], {"hovedbranchekoder": "620100,620200", "reklamebeskyttet": "false", "limit": "5"})

    def test_11_oevrige_kald(self):
        self.cvr.regnskab("36455071", dato="2024-06-30", omgjort=True)
        self.assertEqual(sidste()["felter"], {"cvr_nummer": "36455071", "dato": "2024-06-30", "omgjort": "true"})
        self.cvr.roller("36455071", kun_aktive=False)
        self.assertEqual(sidste()["felter"], {"cvr_nummer": "36455071", "aktiv": "false"})
        for m in ("ejere", "datterselskaber", "ansatte"):
            getattr(self.cvr, m)("36455071")
            self.assertEqual(sidste()["sti"], "/api/virksomhed/" + m)
        self.assertEqual(len(self.cvr.produktionsenhed(["1004862579", "1004862580"])), 2)
        self.assertEqual(len(self.cvr.produktionsenhed_paa_adresse("Nybrovej 410 2800")), 1)
        self.assertEqual(len(self.cvr.soeg_navn("Rishah")), 1)

    def test_12_https_og_tom_noegle(self):
        with self.assertRaises(ValueError):
            Client("cvr_x", "http://cvrkode.dk")
        with self.assertRaises(ValueError):
            Client(" ")
        self.assertNotIn("cvr_test_gyldig", repr(self.cvr))

    def test_13_ingen_server(self):
        e = self.fejl(Client("cvr_x", "http://127.0.0.1:1", sekunder=3).test_api_key)
        self.assertEqual((e.fejlkode, e.er_midlertidig), ("forbindelse", True))

    def test_14_kort_graensetilfaelde(self):
        v = {"virksomhedMetadata": {"sammensatStatus": "OPHØRT"}, "livsforloeb": [{"periode": {"gyldigTil": None}}]}
        self.assertFalse(kort(v)["aktiv"])
        self.assertFalse(kort({"livsforloeb": [{"periode": {"gyldigTil": "2020-01-01"}}]})["aktiv"])
        self.assertFalse(kort({})["aktiv"])
        self.assertEqual(adresselinje({"vejnavn": "Vej", "husnummerFra": 2, "bogstavFra": "A", "husnummerTil": 4}), "Vej 2A-4")
        self.assertEqual(adresselinje({"fritekst": "Matr. 7b"}), "Matr. 7b")


if __name__ == "__main__":
    unittest.main(verbosity=2)
