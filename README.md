# cvrkode – færdige pakker til alle de store sprog

[cvrkode](https://cvrkode.dk) giver danske CVR-data gennem en enkel API: virksomheder, produktionsenheder, regnskaber, ejere, datterselskaber, roller, ansatte og målgruppesøgning. Her ligger færdige pakker til seks sprog. De kender alle kald og de faste fejlkoder, venter selv og prøver igen, når grænsen pr. sekund er nået, og sender kun nøglen over en krypteret forbindelse.

| Sprog | Installation | Mappe |
|---|---|---|
| PHP | `composer require cvrkode/cvrkode` | [php](php) |
| JavaScript og TypeScript | `npm install cvrkode` | [js](js) |
| Python | `pip install cvrkode` | [python](python) |
| C# og .NET | `dotnet add package Cvrkode` | [dotnet](dotnet) |
| Go | `go get github.com/cvrkode/cvrkode/go@v1.1.0` | [go](go) |
| Java (JitPack) | `com.github.cvrkode:cvrkode:v1.1.0` | [java](java) |

Til alle andre sprog er hele API'et beskrevet i OpenAPI 3.1: [openapi/openapi.yaml](openapi/openapi.yaml), også på https://cvrkode.dk/openapi.yaml.

Dokumentation: https://cvrkode.dk/dokumentation.php

## Prøver

Alle pakker prøves mod den samme falske cvrkode i [proeve/server.py](proeve/server.py), der følger dokumentationen. Vejledningen til hvert sprog står i mappens README.

## Udgivelse

Alle pakker har samme versionsnummer. Et mærke `vX.Y.Z` på arkivet kører prøverne for alle sprog og udgiver derefter alle pakker på én gang: npm, PyPI og nuget.org direkte fra GitHub uden nøgler, Go med et mærke `go/vX.Y.Z`, mens Packagist og JitPack henter selv.

## Licens

MIT. Udgivet af Rishah ApS, CVR 36455071, under navnet cvrkode. Spørgsmål: support@cvrkode.dk.
