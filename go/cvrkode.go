// Package cvrkode er en klient til cvrkode — danske CVR-data gennem en enkel API.
//
//	cvr, err := cvrkode.New(os.Getenv("CVRKODE_NOEGLE"))
//	liste, err := cvr.Virksomhed(ctx, "36455071")
//	fmt.Println(cvrkode.Kort(liste[0]).Navn)
//
// Nøglen hører hjemme på serveren. Send den aldrig ud til en browser eller en app.
package cvrkode

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"regexp"
	"strconv"
	"strings"
	"time"
)

// Version er pakkens version.
const Version = "1.1.0"

// StandardAdresse er adressen på cvrkode.
const StandardAdresse = "https://cvrkode.dk"

// Post er en virksomhed, P-enhed eller anden post i Erhvervsstyrelsens eget format.
type Post = map[string]any

// Fejl er en fejl fra cvrkode, eller forbindelse/ugyldigt_svar fra klienten.
// Læs den faste kode i Fejlkode.
type Fejl struct {
	Fejlkode   string
	Besked     string
	HTTPStatus int
	// RetryAfter er sekunder, der skal ventes (kun ved for_mange_kald), ellers 0.
	RetryAfter int
}

func (e *Fejl) Error() string { return "cvrkode: " + e.Fejlkode + ": " + e.Besked }

// Midlertidig fortæller, om det kan betale sig at prøve igen om lidt.
func (e *Fejl) Midlertidig() bool {
	switch e.Fejlkode {
	case "for_mange_kald", "registret_svarer_ikke", "forbindelse", "intern_fejl":
		return true
	}
	return false
}

// ErrUgyldigtInput gives (indpakket), når et felt har en form, der ikke kan sendes. Intet er sendt.
var ErrUgyldigtInput = errors.New("cvrkode: ugyldigt input")

func ugyldig(besked string) error { return fmt.Errorf("%w: %s", ErrUgyldigtInput, besked) }

// Client taler med cvrkode. Den må deles mellem goroutiner.
type Client struct {
	noegle        string
	adresse       string
	forsoegVed429 int
	http          *http.Client
}

// Valg ændrer en Client.
type Valg func(*Client)

// MedAdresse bruges kun til prøver: en anden adresse end https://cvrkode.dk.
func MedAdresse(a string) Valg { return func(c *Client) { c.adresse = a } }

// MedTimeout sætter, hvor længe der højst ventes på et svar. Standard 30 sekunder.
func MedTimeout(d time.Duration) Valg { return func(c *Client) { c.http.Timeout = d } }

// MedForsoegVed429 sætter, hvor mange gange et kald prøves igen ved for_mange_kald. Standard 1.
func MedForsoegVed429(n int) Valg { return func(c *Client) { c.forsoegVed429 = n } }

// New laver en Client med nøglen fra profilsiden på cvrkode.dk.
func New(noegle string, valg ...Valg) (*Client, error) {
	if strings.TrimSpace(noegle) == "" || strings.ContainsAny(noegle, " \t\r\n") {
		return nil, ugyldig("API-nøglen er tom eller indeholder mellemrum")
	}
	c := &Client{
		noegle:        noegle,
		adresse:       StandardAdresse,
		forsoegVed429: 1,
		http: &http.Client{
			Timeout: 30 * time.Second,
			// Følg aldrig en omdirigering: nøglen må ikke sendes videre til en anden adresse.
			CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse },
		},
	}
	for _, v := range valg {
		v(c)
	}
	u, err := url.Parse(c.adresse)
	if err != nil {
		return nil, ugyldig("adressen er ikke gyldig")
	}
	h := u.Hostname()
	lokal := h == "127.0.0.1" || h == "localhost" || h == "::1"
	if u.Scheme != "https" && !(u.Scheme == "http" && lokal) {
		return nil, ugyldig("adressen skal begynde med https://")
	}
	c.adresse = strings.TrimRight(c.adresse, "/")
	return c, nil
}

// TestAPIKey prøver nøglen. Tæller ikke som et opslag.
func (c *Client) TestAPIKey(ctx context.Context) (map[string]any, error) {
	var ud map[string]any
	return ud, c.hent(ctx, "/api/test/apikey", nil, &ud)
}

// Virksomhed slår en eller flere virksomheder op på CVR-nummer (højst 10).
// Listen er tom, hvis registret ikke kender nummeret.
func (c *Client) Virksomhed(ctx context.Context, cvrNumre ...string) ([]Post, error) {
	n, err := numre(cvrNumre, 8, "CVR-nummer", 10)
	if err != nil {
		return nil, err
	}
	return c.liste(ctx, "/api/cvr/virksomhed", url.Values{"cvr_nummer": {n}})
}

// SoegNavn søger på navn. Alle ord skal passe. Højst 25.
func (c *Client) SoegNavn(ctx context.Context, navn string) ([]Post, error) {
	navn = strings.TrimSpace(navn)
	if l := len([]rune(navn)); l < 1 || l > 200 {
		return nil, ugyldig("navnet skal være 1–200 tegn")
	}
	return c.liste(ctx, "/api/cvr/virksomhed", url.Values{"navn": {navn}})
}

// Produktionsenhed slår en eller flere produktionsenheder op på P-nummer (højst 10).
func (c *Client) Produktionsenhed(ctx context.Context, pNumre ...string) ([]Post, error) {
	n, err := numre(pNumre, 10, "P-nummer", 10)
	if err != nil {
		return nil, err
	}
	return c.liste(ctx, "/api/cvr/produktionsenhed", url.Values{"p_nummer": {n}})
}

// ProduktionsenhedPaaAdresse finder produktionsenheder på en adresse, fx «Nybrovej 410 2800».
func (c *Client) ProduktionsenhedPaaAdresse(ctx context.Context, adresse string) ([]Post, error) {
	adresse = strings.TrimSpace(adresse)
	if adresse == "" {
		return nil, ugyldig("adressen mangler")
	}
	return c.liste(ctx, "/api/cvr/produktionsenhed", url.Values{"adresse": {adresse}})
}

// RegnskabValg er valgfri felter til Regnskab.
type RegnskabValg struct {
	// Dato som ÅÅÅÅ-MM-DD: kun regnskaber, hvis periode indeholder datoen.
	Dato string
	// Omgjort giver også regnskaber, der senere er rettet.
	Omgjort bool
}

// Regnskab giver virksomhedens regnskaber, nyeste først.
func (c *Client) Regnskab(ctx context.Context, cvrNummer string, valg RegnskabValg) ([]Post, error) {
	n, err := numre([]string{cvrNummer}, 8, "CVR-nummer", 1)
	if err != nil {
		return nil, err
	}
	f := url.Values{"cvr_nummer": {n}}
	if valg.Dato != "" {
		if t, err := time.Parse("2006-01-02", valg.Dato); err != nil || t.Format("2006-01-02") != valg.Dato {
			return nil, ugyldig("datoen skal skrives som ÅÅÅÅ-MM-DD")
		}
		f.Set("dato", valg.Dato)
	}
	if valg.Omgjort {
		f.Set("omgjort", "true")
	}
	return c.liste(ctx, "/api/cvr/regnskab", f)
}

// Ejere giver de legale ejere og videre op gennem ejere, der selv er virksomheder.
func (c *Client) Ejere(ctx context.Context, cvrNummer string) ([]Post, error) {
	return c.etNummer(ctx, "/api/virksomhed/ejere", cvrNummer, nil)
}

// Datterselskaber giver de virksomheder, virksomheden ejer, og videre ned.
func (c *Client) Datterselskaber(ctx context.Context, cvrNummer string) ([]Post, error) {
	return c.etNummer(ctx, "/api/virksomhed/datterselskaber", cvrNummer, nil)
}

// Roller giver direktion, bestyrelse m.fl. kunAktive=false giver også tidligere roller.
func (c *Client) Roller(ctx context.Context, cvrNummer string, kunAktive bool) ([]Post, error) {
	var ekstra url.Values
	if !kunAktive {
		ekstra = url.Values{"aktiv": {"false"}}
	}
	return c.etNummer(ctx, "/api/virksomhed/roller", cvrNummer, ekstra)
}

// Ansatte giver ansatte og årsværk pr. måned, kvartal og år, nyeste først.
func (c *Client) Ansatte(ctx context.Context, cvrNummer string) ([]Post, error) {
	return c.etNummer(ctx, "/api/virksomhed/ansatte", cvrNummer, nil)
}

// Soegefilter er felterne til målgruppesøgning. Tomme felter sendes ikke.
// Husk: virksomheder med reklamebeskyttet = true må ikke kontaktes med henblik på direkte markedsføring.
type Soegefilter struct {
	Hovedbranchekoder  []string
	Bibranchekoder     []string
	Virksomhedsformer  []string
	Postnumre          []string
	Kommunekoder       []string
	StiftelsesdatoMin  string
	StiftelsesdatoMax  string
	Reklamebeskyttet   *bool
	Kontaktoplysninger *bool
	AnsatteMin         *int
	AnsatteMax         *int
	AarsvaerkMin       *float64
	AarsvaerkMax       *float64
	Limit              int
	PaginationToken    string
}

// Soegeresultat er én side af en målgruppesøgning. PaginationToken er tom, når der ikke er flere.
type Soegeresultat struct {
	PaginationToken string `json:"-"`
	Virksomheder    []Post `json:"virksomheder"`
}

// Soeg laver en målgruppesøgning.
func (c *Client) Soeg(ctx context.Context, f Soegefilter) (*Soegeresultat, error) {
	v := url.Values{}
	liste := func(n string, l []string) {
		if len(l) > 0 {
			v.Set(n, strings.Join(l, ","))
		}
	}
	tekst := func(n, s string) {
		if s != "" {
			v.Set(n, s)
		}
	}
	liste("hovedbranchekoder", f.Hovedbranchekoder)
	liste("bibranchekoder", f.Bibranchekoder)
	liste("virksomhedsformer", f.Virksomhedsformer)
	liste("postnumre", f.Postnumre)
	liste("kommunekoder", f.Kommunekoder)
	tekst("stiftelsesdato_min", f.StiftelsesdatoMin)
	tekst("stiftelsesdato_max", f.StiftelsesdatoMax)
	if f.Reklamebeskyttet != nil {
		v.Set("reklamebeskyttet", strconv.FormatBool(*f.Reklamebeskyttet))
	}
	if f.Kontaktoplysninger != nil {
		v.Set("kontaktoplysninger", strconv.FormatBool(*f.Kontaktoplysninger))
	}
	if f.AnsatteMin != nil {
		v.Set("ansatte_min", strconv.Itoa(*f.AnsatteMin))
	}
	if f.AnsatteMax != nil {
		v.Set("ansatte_max", strconv.Itoa(*f.AnsatteMax))
	}
	if f.AarsvaerkMin != nil {
		v.Set("aarsvaerk_min", strconv.FormatFloat(*f.AarsvaerkMin, 'f', -1, 64))
	}
	if f.AarsvaerkMax != nil {
		v.Set("aarsvaerk_max", strconv.FormatFloat(*f.AarsvaerkMax, 'f', -1, 64))
	}
	if f.Limit > 0 {
		v.Set("limit", strconv.Itoa(f.Limit))
	}
	tekst("pagination_token", f.PaginationToken)

	var raa struct {
		PaginationToken any    `json:"pagination_token"`
		Virksomheder    []Post `json:"virksomheder"`
	}
	if err := c.hent(ctx, "/api/virksomhed/soeg", v, &raa); err != nil {
		return nil, err
	}
	ud := &Soegeresultat{Virksomheder: raa.Virksomheder}
	switch t := raa.PaginationToken.(type) {
	case string:
		ud.PaginationToken = t
	case float64:
		ud.PaginationToken = strconv.FormatFloat(t, 'f', -1, 64)
	}
	return ud, nil
}

// Bool og Int giver en pointer, til felterne i Soegefilter.
func Bool(b bool) *bool { return &b }

// Int giver en pointer til et tal.
func Int(i int) *int { return &i }

/* ------------------------------------------------------------------ */

func (c *Client) etNummer(ctx context.Context, sti, cvrNummer string, ekstra url.Values) ([]Post, error) {
	n, err := numre([]string{cvrNummer}, 8, "CVR-nummer", 1)
	if err != nil {
		return nil, err
	}
	f := url.Values{"cvr_nummer": {n}}
	for k, v := range ekstra {
		f[k] = v
	}
	return c.liste(ctx, sti, f)
}

func (c *Client) liste(ctx context.Context, sti string, f url.Values) ([]Post, error) {
	var ud []Post
	if err := c.hent(ctx, sti, f, &ud); err != nil {
		return nil, err
	}
	if ud == nil {
		ud = []Post{}
	}
	return ud, nil
}

func (c *Client) hent(ctx context.Context, sti string, f url.Values, ud any) error {
	adr := c.adresse + sti
	if len(f) > 0 {
		adr += "?" + strings.ReplaceAll(f.Encode(), "+", "%20")
	}

	var status int
	var krop []byte
	var retryAfter int
	for forsoeg := 0; ; forsoeg++ {
		req, err := http.NewRequestWithContext(ctx, http.MethodGet, adr, nil)
		if err != nil {
			return &Fejl{Fejlkode: "forbindelse", Besked: err.Error()}
		}
		req.Header.Set("Authorization", "Bearer "+c.noegle)
		req.Header.Set("Accept", "application/json")
		req.Header.Set("User-Agent", "cvrkode-go/"+Version)

		svar, err := c.http.Do(req)
		if err != nil {
			return &Fejl{Fejlkode: "forbindelse", Besked: "cvrkode kunne ikke nås: " + err.Error()}
		}
		krop, err = io.ReadAll(io.LimitReader(svar.Body, 64<<20))
		svar.Body.Close()
		if err != nil {
			return &Fejl{Fejlkode: "forbindelse", Besked: "svaret blev afbrudt: " + err.Error()}
		}
		status = svar.StatusCode
		retryAfter, _ = strconv.Atoi(svar.Header.Get("Retry-After"))

		if status == http.StatusTooManyRequests && forsoeg < c.forsoegVed429 {
			vent := retryAfter
			if vent < 1 {
				vent = 1
			}
			if vent > 5 {
				vent = 5
			}
			select {
			case <-ctx.Done():
				return &Fejl{Fejlkode: "forbindelse", Besked: ctx.Err().Error()}
			case <-time.After(time.Duration(vent) * time.Second):
			}
			continue
		}
		break
	}

	if status >= 200 && status < 300 {
		if err := json.Unmarshal(krop, ud); err != nil {
			return &Fejl{Fejlkode: "ugyldigt_svar", Besked: "svaret fra cvrkode kunne ikke læses", HTTPStatus: status}
		}
		return nil
	}

	var d struct {
		Fejl   string `json:"fejl"`
		Besked string `json:"besked"`
	}
	_ = json.Unmarshal(krop, &d)
	e := &Fejl{Fejlkode: d.Fejl, Besked: d.Besked, HTTPStatus: status}
	if e.Fejlkode == "" {
		e.Fejlkode = "ugyldigt_svar"
	}
	if e.Besked == "" {
		e.Besked = fmt.Sprintf("cvrkode svarede %d", status)
	}
	if status == http.StatusTooManyRequests {
		e.RetryAfter = retryAfter
		if e.RetryAfter < 1 {
			e.RetryAfter = 1
		}
	}
	return e
}

var rens = regexp.MustCompile(`[\s.\-]`)

func numre(ind []string, cifre int, navn string, hoejst int) (string, error) {
	var liste []string
	for _, s := range ind {
		liste = append(liste, strings.Split(s, ",")...)
	}
	m := regexp.MustCompile(`^\d{` + strconv.Itoa(cifre) + `}$`)
	var ud []string
	set := map[string]bool{}
	for _, r := range liste {
		// Mellemrum, punktum, bindestreg og «DK» foran er almindeligt, når et menneske har skrevet nummeret.
		n := rens.ReplaceAllString(r, "")
		if len(n) >= 2 && strings.EqualFold(n[:2], "DK") {
			n = n[2:]
		}
		if !m.MatchString(n) {
			return "", ugyldig(fmt.Sprintf("%s skal være præcis %d cifre", navn, cifre))
		}
		if !set[n] {
			set[n] = true
			ud = append(ud, n)
		}
	}
	if len(ud) == 0 || len(liste) > hoejst {
		return "", ugyldig(fmt.Sprintf("send mellem 1 og %d numre", hoejst))
	}
	return strings.Join(ud, ","), nil
}
