# Postcodes-Service

API für die Autovervollständigung deutscher Postleitzahlen (Symfony 7.4, SQLite).

Die Rohdaten (DATAFACTORY BASIC der Deutschen Post) sind lizenziert und gehören nicht in dieses Repository.

## API

`GET /api/postcodes?q=010&limit=10`

| Parameter | Bedeutung |
|---|---|
| `q` | Anfang der PLZ, Anfang des Ortsnamens oder beides (`01067 Dres`). `ü` und `ue` sind gleichwertig. |
| `limit` | Höchstzahl der Treffer, 1 bis 50, Standard 10 |
| `all` | `1` liefert auch PLZ für Postfächer, Großempfänger und Aktionen. Standard: nur PLZ mit Zustellung |

```json
[{"postcode": "01067", "city": "Dresden", "state": "Sachsen"}]
```

`state` ist `null` bei den österreichischen Orten mit deutscher PLZ (z. B. 87491 Jungholz).
Fehler haben die Form `{"error": "..."}`: 400 bei ungültigen Parametern, 503 vor dem ersten Import.

## Quartalsimport

Auf der Startseite `/` anmelden (Benutzer `admin`, Passwort siehe Container-Log) und die Rohdatei hochladen. Alternativ per Befehl:

```
php bin/console app:postcodes:import <Datei>
```

Beides legt die Datenbank bei Bedarf an und ersetzt den gesamten Bestand. Bei einem Fehler bleiben die alten Daten aktiv.
Enthält die neue Datei über 20 % weniger Einträge als bisher, bricht der Import ab, sofern er nicht erzwungen wird (Häkchen bzw. `--force`).

## Portainer

*Stacks → Add stack → Repository* wählen, die Adresse dieses Repositorys eintragen und den Stack starten. Der Service läuft dann auf Port 8095.

Das Admin-Passwort wird beim ersten Start erzeugt und steht im Log des Containers. Es bleibt bei Updates gleich.

Optionale Umgebungsvariablen des Stacks:

| Variable | Bedeutung |
|---|---|
| `ADMIN_PASSWORD` | Eigenes Passwort für die Admin-Seite statt des erzeugten |
| `PORT` | Port des Service, im Container und auf dem Host gleich, Standard 8095. Ein Reverse Proxy im selben Docker-Netzwerk erreicht ihn unter `http://plz-web:<PORT>`. |
| `IMPORT_DIR` | Ordner auf dem Docker-Host, der im Container als `/import` für den Import per Befehl bereitsteht, Standard `/opt/postcodes-service/import` |

Die Datenbank liegt im Volume `postcodes-data` und übersteht Updates des Stacks.
Der Service spricht nur HTTP. Damit das Admin-Passwort nicht im Klartext übertragen wird, außerhalb des lokalen Netzes einen Reverse Proxy mit HTTPS davorschalten. Die API selbst hat keinen Zugriffsschutz.

## Entwicklung

Das Symfony-Projekt liegt in `html/`.

```
cd html
composer install
symfony serve
php bin/phpunit
```
