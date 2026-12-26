package cvrkode_test

import (
	"context"
	"errors"
	"fmt"
	"log"
	"os"

	"github.com/cvrkode/cvrkode/go"
)

func Example() {
	ctx := context.Background()
	cvr, err := cvrkode.New(os.Getenv("CVRKODE_NOEGLE"))
	if err != nil {
		log.Fatal(err)
	}
	liste, err := cvr.Virksomhed(ctx, "36455071")
	var f *cvrkode.Fejl
	switch {
	case errors.As(err, &f) && f.Midlertidig():
		// prøv igen om lidt
	case err != nil:
		log.Fatal(err)
	case len(liste) > 0:
		v := cvrkode.Kort(liste[0])
		fmt.Println(v.Navn, v.Adresse, v.Postnummer, v.By)
	}
}

func ExampleClient_Soeg() {
	ctx := context.Background()
	cvr, _ := cvrkode.New(os.Getenv("CVRKODE_NOEGLE"))
	f := cvrkode.Soegefilter{
		Hovedbranchekoder: []string{"620100", "620200"},
		Postnumre:         []string{"8000", "8200"},
		Reklamebeskyttet:  cvrkode.Bool(false),
		Limit:             100,
	}
	for {
		side, err := cvr.Soeg(ctx, f)
		if err != nil {
			log.Fatal(err)
		}
		for _, v := range side.Virksomheder {
			fmt.Println(v["cvr_nummer"], v["navn"])
		}
		if side.PaginationToken == "" {
			break
		}
		f.PaginationToken = side.PaginationToken
	}
}
