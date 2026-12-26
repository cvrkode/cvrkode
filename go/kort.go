package cvrkode

import (
	"strconv"
	"strings"
)

// Virksomhedskort er de felter, de fleste har brug for.
type Virksomhedskort struct {
	CVRNummer        string
	Navn             string
	Adresse          string
	CoNavn           string
	Postnummer       string
	By               string
	Kommune          string
	Status           string
	Aktiv            bool
	Reklamebeskyttet bool
}

var ikkeAktiv = []string{"ophør", "ophoer", "konkurs", "tvangsopløs", "tvangsoploes", "opløst", "oploest", "slettet"}

func felt(o map[string]any, navn string) string {
	switch v := o[navn].(type) {
	case string:
		return strings.TrimSpace(v)
	case float64:
		if v == float64(int64(v)) {
			return strconv.FormatInt(int64(v), 10)
		}
	case int:
		return strconv.Itoa(v)
	}
	return ""
}

func obj(o map[string]any, navn string) map[string]any {
	if v, ok := o[navn].(map[string]any); ok {
		return v
	}
	return map[string]any{}
}

// Adresselinje giver vejnavn, husnummer, etage og dør på én linje, som på et brev.
func Adresselinje(a map[string]any) string {
	vej := felt(a, "vejnavn")
	if vej == "" {
		return felt(a, "fritekst")
	}
	linje := vej
	fra := felt(a, "husnummerFra") + felt(a, "bogstavFra")
	til := felt(a, "husnummerTil") + felt(a, "bogstavTil")
	if fra != "" {
		linje += " " + fra
		if til != "" && til != fra {
			linje += "-" + til
		}
	}
	etage, doer := felt(a, "etage"), felt(a, "sidedoer")
	if etage != "" {
		linje += ", " + etage + "."
	}
	if doer != "" {
		if etage == "" {
			linje += ", " + doer
		} else {
			linje += " " + doer
		}
	}
	return linje
}

// Kort giver de vigtigste felter fra én virksomhed i Erhvervsstyrelsens format. Intet netværk.
func Kort(v Post) Virksomhedskort {
	m := obj(v, "virksomhedMetadata")
	a := obj(m, "nyesteBeliggenhedsadresse")
	status := felt(m, "sammensatStatus")
	s := strings.ToLower(status)

	aktiv := false
	stoppet := false
	for _, o := range ikkeAktiv {
		if s != "" && strings.Contains(s, o) {
			stoppet = true
		}
	}
	if !stoppet {
		if liv, ok := v["livsforloeb"].([]any); ok {
			for _, l := range liv {
				lm, _ := l.(map[string]any)
				p := obj(lm, "periode")
				if til, findes := p["gyldigTil"]; findes && til == nil {
					aktiv = true
					break
				}
			}
		}
	}

	by := felt(a, "postdistrikt")
	if by == "" {
		by = felt(a, "bynavn")
	}
	co := felt(a, "conavn")
	if co == "" {
		co = felt(a, "coNavn")
	}
	rb, _ := v["reklamebeskyttet"].(bool)

	return Virksomhedskort{
		CVRNummer:        felt(v, "cvrNummer"),
		Navn:             felt(obj(m, "nyesteNavn"), "navn"),
		Adresse:          Adresselinje(a),
		CoNavn:           co,
		Postnummer:       felt(a, "postnummer"),
		By:               by,
		Kommune:          felt(obj(a, "kommune"), "kommuneNavn"),
		Status:           status,
		Aktiv:            aktiv,
		Reklamebeskyttet: rb,
	}
}
