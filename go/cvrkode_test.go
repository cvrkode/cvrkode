package cvrkode

// Prøver mod prøveserveren (proeve/server.py på port 8090).

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"reflect"
	"strings"
	"testing"
	"time"
)

const adr = "http://127.0.0.1:8090"

var ctx = context.Background()

func klient(t *testing.T, noegle string, valg ...Valg) *Client {
	t.Helper()
	c, err := New(noegle, append([]Valg{MedAdresse(adr)}, valg...)...)
	if err != nil {
		t.Fatal(err)
	}
	return c
}

type sidsteKald struct {
	Sti    string            `json:"sti"`
	Felter map[string]string `json:"felter"`
	Accept string            `json:"accept"`
	Agent  string            `json:"agent"`
}

func sidste(t *testing.T) sidsteKald {
	r, err := http.Get(adr + "/_sidste")
	if err != nil {
		t.Fatal(err)
	}
	defer r.Body.Close()
	var s sidsteKald
	json.NewDecoder(r.Body).Decode(&s)
	return s
}

func antal(t *testing.T) int {
	r, err := http.Get(adr + "/_antal")
	if err != nil {
		t.Fatal(err)
	}
	defer r.Body.Close()
	var a struct{ Antal int }
	json.NewDecoder(r.Body).Decode(&a)
	return a.Antal
}

func fejl(t *testing.T, err error) *Fejl {
	t.Helper()
	var f *Fejl
	if !errors.As(err, &f) {
		t.Fatalf("forventede *Fejl, fik %v", err)
	}
	return f
}

func Test01NoeglenVirker(t *testing.T) {
	ud, err := klient(t, "cvr_test_gyldig").TestAPIKey(ctx)
	if err != nil || ud["user_id"] != "42" {
		t.Fatal(ud, err)
	}
	s := sidste(t)
	if s.Accept != "application/json" || !strings.HasPrefix(s.Agent, "cvrkode-go/") {
		t.Fatal(s)
	}
}

func Test02VirksomhedOgKort(t *testing.T) {
	liste, err := klient(t, "cvr_test_gyldig").Virksomhed(ctx, "DK 3645 5071")
	if err != nil {
		t.Fatal(err)
	}
	if sidste(t).Felter["cvr_nummer"] != "36455071" {
		t.Fatal("forkert nummer sendt")
	}
	k := Kort(liste[0])
	want := Virksomhedskort{CVRNummer: "36455071", Navn: "Rishah ApS", Adresse: "Østerbrogade 226, 1. tv",
		Postnummer: "2100", By: "København Ø", Kommune: "KØBENHAVN", Status: "NORMAL", Aktiv: true}
	if k != want {
		t.Fatalf("%+v", k)
	}
}

func Test03UkendtGiverTomListe(t *testing.T) {
	liste, err := klient(t, "cvr_test_gyldig").Virksomhed(ctx, "12345678")
	if err != nil || liste == nil || len(liste) != 0 {
		t.Fatal(liste, err)
	}
}

func Test04UlovligtSendesAldrig(t *testing.T) {
	c := klient(t, "cvr_test_gyldig")
	foer := antal(t)
	elleve := make([]string, 11)
	for i := range elleve {
		elleve[i] = "36455071"
	}
	for _, err := range []error{
		func() error { _, e := c.Virksomhed(ctx, "1234"); return e }(),
		func() error { _, e := c.Virksomhed(ctx, elleve...); return e }(),
		func() error { _, e := c.Regnskab(ctx, "36455071", RegnskabValg{Dato: "2024-02-30"}); return e }(),
	} {
		if !errors.Is(err, ErrUgyldigtInput) {
			t.Fatal("forventede ErrUgyldigtInput, fik", err)
		}
	}
	if antal(t) != foer {
		t.Fatal("der blev sendt noget")
	}
}

func Test05ForkertNoegle(t *testing.T) {
	_, err := klient(t, "cvr_forkert").TestAPIKey(ctx)
	f := fejl(t, err)
	if f.Fejlkode != "noegle_ugyldig" || f.HTTPStatus != 401 || f.Midlertidig() {
		t.Fatal(f)
	}
}

func Test06UbekraeftetMail(t *testing.T) {
	_, err := klient(t, "cvr_test_mail").TestAPIKey(ctx)
	if f := fejl(t, err); f.Fejlkode != "email_ubekraeftet" || f.HTTPStatus != 403 {
		t.Fatal(f)
	}
}

func Test07VenterVed429(t *testing.T) {
	ud, err := klient(t, "cvr_test_travl").TestAPIKey(ctx)
	if err != nil || ud["user_id"] != "42" {
		t.Fatal(ud, err)
	}
}

func Test08Ved429UdenGenforsoeg(t *testing.T) {
	c := klient(t, "cvr_test_travl", MedForsoegVed429(0))
	var err error
	for i := 0; i < 2 && err == nil; i++ {
		_, err = c.TestAPIKey(ctx)
	}
	f := fejl(t, err)
	if f.Fejlkode != "for_mange_kald" || f.RetryAfter != 1 || !f.Midlertidig() {
		t.Fatal(f)
	}
}

func Test09RegistretSvarerIkke(t *testing.T) {
	_, err := klient(t, "cvr_test_gyldig").Virksomhed(ctx, "99999999")
	if f := fejl(t, err); f.Fejlkode != "registret_svarer_ikke" || f.HTTPStatus != 503 || !f.Midlertidig() {
		t.Fatal(f)
	}
}

func Test10Soeg(t *testing.T) {
	r, err := klient(t, "cvr_test_gyldig").Soeg(ctx, Soegefilter{
		Hovedbranchekoder: []string{"620100", "620200"}, Reklamebeskyttet: Bool(false), Limit: 5})
	if err != nil || len(r.Virksomheder) != 1 || r.PaginationToken != "" {
		t.Fatal(r, err)
	}
	want := map[string]string{"hovedbranchekoder": "620100,620200", "reklamebeskyttet": "false", "limit": "5"}
	if got := sidste(t).Felter; !reflect.DeepEqual(got, want) {
		t.Fatal(got)
	}
}

func Test11OevrigeKald(t *testing.T) {
	c := klient(t, "cvr_test_gyldig")
	if _, err := c.Regnskab(ctx, "36455071", RegnskabValg{Dato: "2024-06-30", Omgjort: true}); err != nil {
		t.Fatal(err)
	}
	if got := sidste(t).Felter; !reflect.DeepEqual(got, map[string]string{"cvr_nummer": "36455071", "dato": "2024-06-30", "omgjort": "true"}) {
		t.Fatal(got)
	}
	c.Roller(ctx, "36455071", false)
	if got := sidste(t).Felter; !reflect.DeepEqual(got, map[string]string{"cvr_nummer": "36455071", "aktiv": "false"}) {
		t.Fatal(got)
	}
	for navn, f := range map[string]func(context.Context, string) ([]Post, error){
		"ejere": c.Ejere, "datterselskaber": c.Datterselskaber, "ansatte": c.Ansatte} {
		if _, err := f(ctx, "36455071"); err != nil || sidste(t).Sti != "/api/virksomhed/"+navn {
			t.Fatal(navn, err)
		}
	}
	if l, _ := c.Produktionsenhed(ctx, "1004862579", "1004862580"); len(l) != 2 {
		t.Fatal(l)
	}
	if l, _ := c.ProduktionsenhedPaaAdresse(ctx, "Nybrovej 410 2800"); len(l) != 1 || sidste(t).Felter["adresse"] != "Nybrovej 410 2800" {
		t.Fatal(l)
	}
	if l, _ := c.SoegNavn(ctx, "Rishah"); len(l) != 1 {
		t.Fatal(l)
	}
}

func Test12HttpsOgTomNoegle(t *testing.T) {
	if _, err := New("cvr_x", MedAdresse("http://cvrkode.dk")); !errors.Is(err, ErrUgyldigtInput) {
		t.Fatal(err)
	}
	if _, err := New(" "); !errors.Is(err, ErrUgyldigtInput) {
		t.Fatal(err)
	}
}

func Test13IngenServer(t *testing.T) {
	c, _ := New("cvr_x", MedAdresse("http://127.0.0.1:1"), MedTimeout(3*time.Second))
	_, err := c.TestAPIKey(ctx)
	if f := fejl(t, err); f.Fejlkode != "forbindelse" || !f.Midlertidig() {
		t.Fatal(f)
	}
}

func Test14KortGraensetilfaelde(t *testing.T) {
	ophoert := Post{"virksomhedMetadata": map[string]any{"sammensatStatus": "OPHØRT"},
		"livsforloeb": []any{map[string]any{"periode": map[string]any{"gyldigTil": nil}}}}
	lukket := Post{"livsforloeb": []any{map[string]any{"periode": map[string]any{"gyldigTil": "2020-01-01"}}}}
	if Kort(ophoert).Aktiv || Kort(lukket).Aktiv || Kort(Post{}).Aktiv {
		t.Fatal("skulle ikke være aktiv")
	}
	if a := Adresselinje(map[string]any{"vejnavn": "Vej", "husnummerFra": 2.0, "bogstavFra": "A", "husnummerTil": 4.0}); a != "Vej 2A-4" {
		t.Fatal(a)
	}
	if a := Adresselinje(map[string]any{"fritekst": "Matr. 7b"}); a != "Matr. 7b" {
		t.Fatal(a)
	}
}
