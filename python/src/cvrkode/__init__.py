"""Klient til cvrkode — danske CVR-data gennem en enkel API.

    from cvrkode import Client, kort
    cvr = Client(os.environ["CVRKODE_NOEGLE"])
    v = cvr.virksomhed("36455071")[0]
    print(kort(v)["navn"])

Nøglen hører hjemme på serveren. Send den aldrig ud til en browser eller en app.
"""
from __future__ import annotations

import datetime as _dt
import json
import re
import time
import urllib.error
import urllib.parse
import urllib.request
from typing import Any, Iterable, Optional, Union

__all__ = ["Client", "CvrkodeFejl", "kort", "adresselinje", "VERSION", "STANDARD_ADRESSE"]

VERSION = "1.1.0"
STANDARD_ADRESSE = "https://cvrkode.dk"

Nummer = Union[str, int]
Numre = Union[Nummer, Iterable[Nummer]]

_MIDLERTIDIG = {"for_mange_kald", "registret_svarer_ikke", "forbindelse", "intern_fejl"}

_SOEGEFELTER = {
    "hovedbranchekoder", "bibranchekoder", "virksomhedsformer", "postnumre", "kommunekoder",
    "stiftelsesdato_min", "stiftelsesdato_max", "reklamebeskyttet", "kontaktoplysninger",
    "ansatte_min", "ansatte_max", "aarsvaerk_min", "aarsvaerk_max", "limit", "pagination_token",
}


class CvrkodeFejl(Exception):
    """Kastes, når et kald ikke lykkes. Læs den faste kode i ``fejlkode``.

    Fra cvrkode: ugyldig_forespoergsel, noegle_mangler, noegle_ugyldig, kunde_spaerret,
    email_ubekraeftet, metode_ikke_tilladt, for_mange_kald, intern_fejl, registret_svarer_ikke.
    Fra klienten: forbindelse, ugyldigt_svar.
    """

    def __init__(self, fejlkode: str, besked: str, http_status: int = 0, retry_after: Optional[int] = None):
        super().__init__(besked)
        self.fejlkode = fejlkode
        self.besked = besked
        self.http_status = http_status
        self.retry_after = retry_after

    @property
    def er_midlertidig(self) -> bool:
        """Kan det betale sig at prøve igen om lidt?"""
        return self.fejlkode in _MIDLERTIDIG


class Client:
    """Klient til cvrkode.

    :param noegle: API-nøglen fra profilsiden på cvrkode.dk.
    :param adresse: Kun til prøver: en anden adresse end https://cvrkode.dk.
    :param sekunder: Hvor længe der højst ventes på et svar.
    :param forsoeg_ved_429: Så mange gange prøves et kald igen ved for_mange_kald. 0 slår det fra.
    """

    def __init__(self, noegle: str, adresse: str = STANDARD_ADRESSE, sekunder: float = 30,
                 forsoeg_ved_429: int = 1):
        if not isinstance(noegle, str) or noegle.strip() == "" or re.search(r"\s", noegle):
            raise ValueError("API-nøglen er tom eller indeholder mellemrum.")
        u = urllib.parse.urlsplit(adresse)
        lokal = (u.hostname or "") in ("127.0.0.1", "localhost", "::1")
        if u.scheme != "https" and not (u.scheme == "http" and lokal):
            # Nøglen sendes aldrig ukrypteret ud over nettet.
            raise ValueError("Adressen skal begynde med https://.")
        self._noegle = noegle
        self._adresse = adresse.rstrip("/")
        self._sekunder = sekunder
        self._forsoeg_ved_429 = forsoeg_ved_429

    def __repr__(self) -> str:  # nøglen må aldrig stå i en log
        return f"cvrkode.Client(adresse={self._adresse!r})"

    # ------------------------------------------------------------------ kaldene

    def test_api_key(self) -> dict:
        """Prøv nøglen. Tæller ikke som et opslag."""
        return self._hent("/api/test/apikey", {})

    def virksomhed(self, cvr_numre: Numre) -> list:
        """En eller flere virksomheder på CVR-nummer (højst 10). Tom liste, hvis registret ikke kender nummeret."""
        return self._hent("/api/cvr/virksomhed", {"cvr_nummer": _numre(cvr_numre, 8, "CVR-nummer")})

    def soeg_navn(self, navn: str) -> list:
        """Søg på navn. Alle ord skal passe. Højst 25."""
        n = (navn or "").strip()
        if not 1 <= len(n) <= 200:
            raise ValueError("Navnet skal være 1–200 tegn.")
        return self._hent("/api/cvr/virksomhed", {"navn": n})

    def produktionsenhed(self, p_numre: Numre) -> list:
        """En eller flere produktionsenheder på P-nummer (højst 10)."""
        return self._hent("/api/cvr/produktionsenhed", {"p_nummer": _numre(p_numre, 10, "P-nummer")})

    def produktionsenhed_paa_adresse(self, adresse: str) -> list:
        """Produktionsenheder på en adresse, fx «Nybrovej 410 2800»."""
        a = (adresse or "").strip()
        if a == "":
            raise ValueError("Adressen mangler.")
        return self._hent("/api/cvr/produktionsenhed", {"adresse": a})

    def regnskab(self, cvr_nummer: Nummer, dato: Optional[str] = None, omgjort: bool = False) -> list:
        """Regnskaber. ``dato`` (ÅÅÅÅ-MM-DD): kun perioder, der indeholder datoen. ``omgjort``: også rettede."""
        f = {"cvr_nummer": _numre(cvr_nummer, 8, "CVR-nummer", 1)}
        if dato is not None:
            f["dato"] = _dato(dato)
        if omgjort:
            f["omgjort"] = "true"
        return self._hent("/api/cvr/regnskab", f)

    def ejere(self, cvr_nummer: Nummer) -> list:
        """Legale ejere og videre op gennem ejere, der selv er virksomheder."""
        return self._hent("/api/virksomhed/ejere", {"cvr_nummer": _numre(cvr_nummer, 8, "CVR-nummer", 1)})

    def datterselskaber(self, cvr_nummer: Nummer) -> list:
        """De virksomheder, virksomheden ejer, og videre ned."""
        return self._hent("/api/virksomhed/datterselskaber", {"cvr_nummer": _numre(cvr_nummer, 8, "CVR-nummer", 1)})

    def roller(self, cvr_nummer: Nummer, kun_aktive: bool = True) -> list:
        """Direktion, bestyrelse m.fl. ``kun_aktive=False`` giver også tidligere roller."""
        f = {"cvr_nummer": _numre(cvr_nummer, 8, "CVR-nummer", 1)}
        if not kun_aktive:
            f["aktiv"] = "false"
        return self._hent("/api/virksomhed/roller", f)

    def ansatte(self, cvr_nummer: Nummer) -> list:
        """Ansatte og årsværk pr. måned, kvartal og år, nyeste først."""
        return self._hent("/api/virksomhed/ansatte", {"cvr_nummer": _numre(cvr_nummer, 8, "CVR-nummer", 1)})

    def soeg(self, filter: Optional[dict] = None, **felter: Any) -> dict:
        """Målgruppesøgning, fx ``soeg(hovedbranchekoder=["620100"], reklamebeskyttet=False)``.

        Husk: virksomheder med reklamebeskyttet = True må ikke kontaktes med henblik på direkte markedsføring.
        """
        alle = dict(filter or {}, **felter)
        f = {}
        for navn, v in alle.items():
            if navn not in _SOEGEFELTER:
                raise ValueError("Ukendt felt i søgningen: " + navn)
            if v is None:
                continue
            if isinstance(v, bool):
                f[navn] = "true" if v else "false"
            elif isinstance(v, (list, tuple, set)):
                f[navn] = ",".join(str(x) for x in v)
            else:
                f[navn] = str(v)
        return self._hent("/api/virksomhed/soeg", f)

    # ------------------------------------------------------------------ selve kaldet

    def _hent(self, sti: str, felter: dict) -> Any:
        url = self._adresse + sti + ("?" + urllib.parse.urlencode(felter, quote_via=urllib.parse.quote) if felter else "")
        req = urllib.request.Request(url, method="GET", headers={
            "Authorization": "Bearer " + self._noegle,
            "Accept": "application/json",
            "User-Agent": "cvrkode-python/" + VERSION,
        })
        opener = urllib.request.build_opener(_IngenOmdirigering)

        forsoeg = 0
        while True:
            try:
                with opener.open(req, timeout=self._sekunder) as r:
                    status, krop, ra = r.status, r.read(), r.headers.get("Retry-After")
            except urllib.error.HTTPError as e:
                status, krop, ra = e.code, e.read(), e.headers.get("Retry-After")
            except (urllib.error.URLError, OSError) as e:
                raise CvrkodeFejl("forbindelse", "cvrkode kunne ikke nås: " + str(getattr(e, "reason", e))) from None

            retry_after = int(ra) if ra and ra.isdigit() else None
            if status == 429 and forsoeg < self._forsoeg_ved_429:
                forsoeg += 1
                time.sleep(max(1, min(5, retry_after or 1)))
                continue
            break

        try:
            data = json.loads(krop.decode("utf-8"))
        except (ValueError, UnicodeDecodeError):
            data = None

        if 200 <= status < 300:
            if not isinstance(data, (dict, list)):
                raise CvrkodeFejl("ugyldigt_svar", "Svaret fra cvrkode kunne ikke læses.", status)
            return data

        d = data if isinstance(data, dict) else {}
        raise CvrkodeFejl(
            d["fejl"] if isinstance(d.get("fejl"), str) else "ugyldigt_svar",
            d["besked"] if isinstance(d.get("besked"), str) else f"cvrkode svarede {status}.",
            status,
            (retry_after or 1) if status == 429 else None,
        )


class _IngenOmdirigering(urllib.request.HTTPRedirectHandler):
    """Følg aldrig en omdirigering: nøglen må ikke sendes videre til en anden adresse."""

    def redirect_request(self, *a, **k):
        return None


def _numre(ind: Numre, cifre: int, navn: str, hoejst: int = 10) -> str:
    liste = [ind] if isinstance(ind, (str, int)) else list(ind)
    if len(liste) == 1 and isinstance(liste[0], str):
        liste = liste[0].split(",")
    ud: list = []
    for raa in liste:
        # Mellemrum, punktum, bindestreg og «DK» foran er almindeligt, når et menneske har skrevet nummeret.
        n = re.sub(r"^DK", "", re.sub(r"[\s.\-]", "", str(raa)), flags=re.I)
        if not re.fullmatch(r"\d{%d}" % cifre, n):
            raise ValueError(f"{navn} skal være præcis {cifre} cifre.")
        if n not in ud:
            ud.append(n)
    if not ud or len(liste) > hoejst:
        raise ValueError(f"Send mellem 1 og {hoejst} numre.")
    return ",".join(ud)


def _dato(d: str) -> str:
    try:
        if _dt.date.fromisoformat(d).isoformat() == d and re.fullmatch(r"\d{4}-\d{2}-\d{2}", d):
            return d
    except (TypeError, ValueError):
        pass
    raise ValueError("Datoen skal skrives som ÅÅÅÅ-MM-DD.")


# ---------------------------------------------------------------------- kort

_IKKE_AKTIV = ("ophør", "ophoer", "konkurs", "tvangsopløs", "tvangsoploes", "opløst", "oploest", "slettet")


def _felt(o: Any, navn: str) -> str:
    v = o.get(navn) if isinstance(o, dict) else None
    if isinstance(v, str):
        return v.strip()
    if isinstance(v, int) and not isinstance(v, bool):
        return str(v)
    return ""


def _obj(o: Any, navn: str) -> dict:
    v = o.get(navn) if isinstance(o, dict) else None
    return v if isinstance(v, dict) else {}


def adresselinje(a: dict) -> str:
    """Vejnavn, husnummer, etage og dør på én linje, som på et brev."""
    vej = _felt(a, "vejnavn")
    if vej == "":
        return _felt(a, "fritekst")
    linje = vej
    fra = _felt(a, "husnummerFra") + _felt(a, "bogstavFra")
    til = _felt(a, "husnummerTil") + _felt(a, "bogstavTil")
    if fra:
        linje += " " + fra
        if til and til != fra:
            linje += "-" + til
    etage, doer = _felt(a, "etage"), _felt(a, "sidedoer")
    if etage:
        linje += ", " + etage + "."
    if doer:
        linje += (" " if etage else ", ") + doer
    return linje


def kort(v: dict) -> dict:
    """De felter, de fleste har brug for, fra én virksomhed i Erhvervsstyrelsens format. Ingen netværk."""
    m = _obj(v, "virksomhedMetadata")
    a = _obj(m, "nyesteBeliggenhedsadresse")
    status = _felt(m, "sammensatStatus")
    s = status.lower()
    aktiv = False
    if not any(s and o in s for o in _IKKE_AKTIV):
        liv = v.get("livsforloeb") if isinstance(v, dict) else None
        for l in liv if isinstance(liv, list) else []:
            p = _obj(l, "periode")
            if "gyldigTil" in p and p["gyldigTil"] is None:
                aktiv = True
                break
    return {
        "cvr_nummer": _felt(v, "cvrNummer"),
        "navn": _felt(_obj(m, "nyesteNavn"), "navn"),
        "adresse": adresselinje(a),
        "co_navn": _felt(a, "conavn") or _felt(a, "coNavn"),
        "postnummer": _felt(a, "postnummer"),
        "by": _felt(a, "postdistrikt") or _felt(a, "bynavn"),
        "kommune": _felt(_obj(a, "kommune"), "kommuneNavn"),
        "status": status,
        "aktiv": aktiv,
        "reklamebeskyttet": isinstance(v, dict) and v.get("reklamebeskyttet") is True,
    }
