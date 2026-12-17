# ShellyFWCheck

🇬🇧 [English documentation](README.en.md)

Firmware-Übersicht und Updates für Shelly-Geräte in Symcon: **eine Instanz zeigt für alle Shellys die installierte und die verfügbare Firmware** und startet Updates auf Knopfdruck – einzeln, für eine Auswahl oder für alle. Alles läuft lokal über die Geräte selbst, ohne Shelly-App und ohne Cloud-Konto.

Aktuelle Version: 1.0 (Build 45)

**Prüfen verändert nichts. Updates starten nur auf Knopfdruck mit Rückfrage, nie automatisch.**

## Voraussetzungen

- Symcon ab Version 8.0
- Shelly-Geräte ab **Gen2** (Plus, Pro, Mini, Gen3, Gen4). Gen1-Geräte werden erkannt, aber nicht unterstützt.
- Die Geräte müssen von Symcon aus per IP erreichbar sein und selbst ins Internet dürfen (sie laden die Firmware direkt vom Hersteller).

## Installation

- **Module Store:** nach „Shelly Firmware-Check“ suchen und installieren.
- **oder Modulverwaltung:** Hinzufügen → `https://github.com/peterchrisben/ShellyFWCheck`

## Einrichtung

1. Instanz hinzufügen → **Shelly Firmware-Check**.
2. Sind die Geräte passwortgeschützt: unter **Passwort** das **Master-Passwort** eintragen.
3. **Geräte verwalten** aufklappen und dort **Geräte im Netzwerk suchen** drücken – gefundene Shellys erscheinen blau markiert in der Liste darunter. Geräte, die nicht gefunden werden (anderes Netz/VLAN), dort über „Hinzufügen“ mit ihrer IP-Adresse eintragen.
4. **Änderungen übernehmen**. Kurz danach stehen Name, Modell, installierte und verfügbare Version unten in der **Übersicht**.

Solange kein Gerät eingetragen ist, zeigt Symcon „Instanz ist inaktiv“ – das ist normal.

**So sucht das Modul:** Es fragt die Netzwerksuche (mDNS) und dazu das **eigene Netz** von Symcon Adresse für Adresse ab (z. B. `192.168.1.1` bis `192.168.1.254`). So werden auch Shellys gefunden, die sich bei der Netzwerksuche nicht melden – das betrifft z. B. manche Plus 2PM. Das dauert ein paar Sekunden. Antwortet ein von der Netzwerksuche gemeldetes Gerät nicht gleich (schwaches WLAN), fragt das Modul noch einmal mit mehr Geduld nach.

**Shellys in einem anderen Netz** (Gäste-, IoT-Netz, Gartenhaus): Die Suche findet nur Geräte im Netz von Symcon. Unter „Geräte verwalten“ lassen sich bei „Weitere Adressbereiche durchsuchen“ zusätzliche Adressbereiche eintragen, z. B. Von `192.168.20.1`, Bis `192.168.20.254`. Bleibt „Bis“ leer, wird das ganze Netz der Adresse durchsucht; auch die Kurzform `192.168.20.0/24` geht. Höchstens 1024 Adressen je Zeile. Symcon muss das andere Netz erreichen können. Gesucht wird nur beim Knopf „Geräte im Netzwerk suchen“.

**Batteriegeräte** (z. B. Shelly H&T): Haken „Batterie“ in der Geräteliste setzen. Das Gerät wird dann als „Schläft“ gezeigt statt als Fehler und zählt nicht bei „Nicht erreichbar“ mit. Batteriegeräte sind nur rund zwei Sekunden wach. In dieser Zeit fragt das Modul sie nach einem Update (der H&T antwortet in unter einer Sekunde). Solange ein Gerät schläft, wird ein Update auch aus Geräten gleichen Modells abgeleitet: Läuft auf einem anderen H&T schon eine neuere Version, wird sie als verfügbar angezeigt.

**Wach-Signal:** Damit das Modul den richtigen Moment erwischt, in der Spalte „Wach-Signal“ eine Variable auswählen, die beim Aufwachen des Geräts neu geschrieben wird – z. B. die Temperatur aus dem Shelly-Modul (MQTT). Wird sie aktualisiert, fragt das Modul sofort nur dieses Gerät ab.

**Update für ein schlafendes Gerät:** Haken setzen und unter der Liste „Aktualisieren“ drücken (oder oben „Alle Updates starten“). Das Update wird **vorgemerkt** und startet beim nächsten Aufwachen von selbst – auch wenn das Modul noch gar nicht weiß, ob es ein Update gibt: Beim Aufwachen fragt es nach und startet ein vorhandenes Update sofort – das geht auch bei einem gerade von Hand eingetragenen Gerät, das noch nie wach war (bei „Alle Updates starten“ nur Geräte mit bekanntem Update); bestätigt wird es beim Aufwachen danach. Ohne Wach-Signal klappt das nur, wenn das Gerät zufällig bei einer Prüfung wach ist. Vorgemerkte Geräte stehen blau mit gesetztem Haken in der Übersicht. **Abbrechen:** den Haken herausnehmen – die Vormerkung ist sofort aufgehoben, „Änderungen übernehmen“ ist dafür nicht nötig. Auch wer den Haken „Batterie“ in der Geräteliste herausnimmt, verwirft die Vormerkung.

**Tipp für mehrere Geräte:** Erst alle vormerken, dann – wer nicht warten will – die Geräte nacheinander per Taste wecken, am besten mit ein paar Sekunden Abstand. Wachen mehrere Geräte kurz hintereinander auf, arbeitet das Modul sie der Reihe nach ab. Nur während der großen Abfrage aller Geräte („Jetzt prüfen“ oder die automatische Prüfung, dauert rund eine halbe Minute) kann ein Gerät verpasst werden; es bleibt dann vorgemerkt und kommt beim nächsten Aufwachen dran.

Hat ein Gerät ein anderes Passwort: unter „Geräte verwalten“ in seiner Zeile den Haken **Eigenes PW** setzen und das Passwort dort eintragen. Der Benutzername ist bei Shelly immer „admin“.

**Namen – Dialog „Name & Instanz“:** Ein Klick auf den Namen eines Geräts in der Übersicht öffnet den Dialog für dieses Gerät; mehrere Geräte anhaken und **„Name & Instanz …“** (erste Knopfreihe) drücken arbeitet sie nacheinander ab („Gerät 2 von 5“). Im Dialog:
- **Name** – ein Feld für den Namen, vorbelegt mit dem Namen im Shelly (bzw. dem Namen nur im Modul oder einem vorgemerkten Namen).
- Darunter steht, was mit dem Namen passiert, und zwei Schalter:
  - **Shelly umbenennen** – standardmäßig **aus**: Der Name gilt nur in diesem Modul, der Shelly bleibt, wie er ist (so überschreibt niemand versehentlich Namen im Gerät). **An:** Der Name wird im Gerät gespeichert und steht danach auch in der Shelly-App und überall sonst gleich – das ist der beste Weg. Bei schlafenden Batteriegeräten wird er **vorgemerkt** und beim nächsten Aufwachen gespeichert (Übersicht: Zeile blau, „Name „…“ vorgemerkt“; danach grün „Name geändert (Uhrzeit)“).
  - **Symcon-Instanz umbenennen** – die verknüpfte Instanz wird genauso benannt. Nur sichtbar, wenn eine Instanz verknüpft ist.
- **Symcon-Instanz verknüpfen** (aufklappen) – die Instanz des Geräts in Symcon (z. B. aus einem Shelly-Modul) auswählen. Ist eine Instanz verknüpft, heißt der Abschnitt **„Verknüpft mit …“**, und direkt im Dialog steht der Knopf **„…“ öffnen**, der in die Instanz springt. **„Name der Instanz übernehmen“** setzt ihren Namen oben ins Feld; mit „Shelly umbenennen“ landet er dann im Gerät. Das Verknüpfen allein ändert keinen Namen. Die Übersicht zeigt die verknüpfte Instanz in der Spalte **„Instanz“**; ein Klick darauf stellt den Knopf **„Verknüpfte Instanz öffnen“** unter der Liste auf diese Instanz – der Knopf springt dann direkt hin. Das Modul liest die Instanz sonst nur und meldet sie als Referenz an.

**Erledigt-Meldungen:** „Aktualisiert (von …)“ und „Name geändert“ bleiben standardmäßig **dauerhaft** in der Übersicht stehen (bis zum nächsten Update des Geräts). Wer das nicht möchte, stellt unter „Prüfung und Anzeige“ ein: **Erledigt-Meldungen anzeigen für** 1 Stunde / 1 Tag / 1 Woche / dauerhaft – danach verschwinden sie von selbst. Sofort leeren: unter der Liste **„Erledigtes leeren“** (angehakte Geräte) oder über der Übersicht **„Alle Erledigt-Meldungen leeren“**. Der Update-Verlauf behält alles.

Feld leeren und übernehmen verwirft einen Namen nur im Modul bzw. eine Vormerkung – es gilt wieder der Name aus dem Shelly. Namen, die nur in der Shelly-App vergeben werden, liegen in der Cloud und sind für das Modul nicht sichtbar.

Reihenfolge der Anzeige: Name nur im Modul vor Name im Shelly. Name nur im Modul und Verknüpfung gelten sofort (ohne „Änderungen übernehmen“) und hängen an der Geräte-ID – sie bleiben auch bei einer neuen IP-Adresse erhalten. Nach dem letzten Gerät lädt das Formular neu, oben steht eine kurze Zusammenfassung. Per Skript: `SFW_AlignNames($id, '[]', 'device')` (Namen in die Shellys) bzw. `'instance'` (verknüpfte Instanzen umbenennen).

## Bedienung

Über der Übersicht stehen die Knöpfe für alle Geräte, unter der Liste die für die angehakten („Für die angehakten Geräte: …“). Die Suche sitzt im Abschnitt „Geräte verwalten“, die Test-Nachricht im Abschnitt „Push-Nachricht“. Die Titel der Abschnitte zeigen zugeklappt den aktuellen Stand, z. B. „Geräte verwalten – 19 Geräte, davon 4 Batterie“.

| Knopf | Was passiert |
|---|---|
| Jetzt prüfen | fragt alle aktiven Geräte ab |
| Alle Updates starten | startet alle verfügbaren Updates nacheinander, mit Pause dazwischen (Standard 20 Sekunden) |
| Aktualisieren (unter der Liste) | startet die Updates für alle Geräte mit Haken in der Spalte „Auswahl“ der Übersicht (gestartet werden nur Geräte mit verfügbarem Update) |
| Geräte im Netzwerk suchen (in „Geräte verwalten“) | sucht Shellys per mDNS, im eigenen Netz und in den weiteren Adressbereichen; neue Geräte und geänderte IP-Adressen werden in die Liste darunter eingetragen (wirksam nach „Änderungen übernehmen“) |

Nach dem Start eines Updates fragt das Modul jede Minute nach, bis das Gerät die neue Version meldet („Aktualisiert“). Manche Updates laufen im Gerät in mehreren Schritten: Nach dem ersten Anstoß startet das Gerät neu, meldet aber weiter die alte Version. Das Modul erkennt diesen Zwischenschritt und stößt das Update nach etwa einer Minute selbst erneut an (Status „Schritt 2“). Bleibt die Version 15 Minuten unverändert, wird das Gerät wieder freigegeben („Update verfügbar – nicht bestätigt …“) und kann erneut gestartet werden. Schließt das Gerät das Update später von selbst ab, zeigt die nächste Abfrage „Aktuell“.

Ein Klick auf die **IP-Adresse** in der Übersicht öffnet die Weboberfläche des Geräts in einem neuen Fenster.

Die Spalte **Passwort** zeigt, ob die Weboberfläche des Geräts mit einem Passwort geschützt ist („ja“ / „keins“) – so fallen ungeschützte Geräte sofort auf; die Kopfzeile nennt die Anzahl („3 ohne Passwort“). Das Passwort setzt man in der Weboberfläche des Shelly unter Settings → Authentication. Leer bleibt die Spalte, solange das Gerät noch nie geantwortet hat.

**Zum Passwort im Modul:** Es wird wie jede Einstellung eines Moduls in der Konfiguration von Symcon gespeichert (das Passwortfeld blendet es nur aus) – Server und Backups von Symcon sollten also geschützt sein. Übertragen wird es nie im Klartext: Das Modul meldet sich per Digest-Anmeldung (SHA-256) an. Ins Debug oder Log schreibt es das Passwort nicht.

Die Spalte **Auto-Update** zeigt, ob im Gerät selbst das automatische Update eingeschaltet ist (Aus / Stable / Beta). Das ist ein Zeitplan im Gerät; ist er an, aktualisiert sich das Gerät von selbst, unabhängig von diesem Modul.

Umstellen: Haken bei den Geräten setzen und unter der Liste **Auto-Update aus** oder **Auto-Update Stable** (täglich 0 Uhr) drücken. Das Modul entfernt dabei alle bisherigen Update-Zeitpläne des Geräts (auch abgeschaltete Reste) und legt bei „Stable“ genau einen neuen an, im selben Aufbau wie die Shelly-Weboberfläche. Andere Zeitpläne (z. B. Schaltzeiten) bleiben unberührt. Beta lässt sich nur per Skript einschalten.

**Folge-Updates:** Bietet ein Gerät nach einem über das Modul gestarteten Update gleich das nächste an (z. B. 2.0.0 → 2.0.3 → 2.2.0), macht das Modul von selbst weiter, bis die neueste Version installiert ist (höchstens fünf Folge-Updates). Manche Geräte bieten das nächste Update erst einige Minuten nach dem Neustart an – das Modul sieht deshalb nach jedem Update noch 15 Minuten lang jede Minute nach. Abschaltbar unter „Updates“. Updates, die noch gar nicht gestartet wurden („Update verfügbar“), startet das Modul nie von selbst – dafür „Aktualisieren“ (unter der Liste) oder „Alle Updates starten“.

**Push-Nachricht:** Im Abschnitt „Push-Nachricht“ (letzter Abschnitt der Einstellungen) lässt sich eine Kachel-Visualisierung auswählen. Findet eine Prüfung ein neues Update, bekommt sie eine Nachricht („Update verfügbar: Name (Version)“), je Update nur einmal. Ohne Auswahl gibt es keine Nachricht. Mit „Test-Nachricht senden“ direkt daneben lässt sich das ausprobieren (geht an die gespeicherte Visualisierung).

**Update-Verlauf:** Ganz unten im Formular stehen die letzten 50 Versionswechsel mit Zeitpunkt, Gerät, alter und neuer Version und Auslöser (Modul, Folge-Update oder „nicht über das Modul“ für Auto-Update, Weboberfläche, App oder Shelly selbst). Die installierte Version des Moduls steht ganz unten im Formular.

**Bedienung aus der Visualisierung:** Mit dem Haken „Bedienung aus der Visualisierung freigeben“ unter „Updates“ legt das Modul die Variable „Befehl“ an (Jetzt prüfen / Alle Updates starten). Ohne Freigabe gibt es die Variable nicht. Achtung: „Alle Updates starten“ läuft aus der Visualisierung ohne Rückfrage.

Status in der Übersicht: Aktuell · Update verfügbar (gelb) · Update läuft oder vorgemerkt (blau) · Aktualisiert (grün) · Nicht erreichbar / Passwort fehlt / Passwort falsch / Fehler (rot) · Schläft (Batteriegeräte, ohne Farbe).

## Variablen

| Variable | Inhalt |
|---|---|
| Updates verfügbar | Anzahl der Geräte mit Update – z. B. als Auslöser für eine Benachrichtigung |
| Geräte | Anzahl der aktiven Geräte |
| Nicht erreichbar | Anzahl der Geräte, die bei der letzten Prüfung nicht geantwortet haben (wer beim ersten Mal nicht antwortet, wird noch einmal mit mehr Geduld gefragt) |
| Geräte mit Update | Namen der Geräte mit Update, durch Komma getrennt |
| Letzte Prüfung | Zeitpunkt der letzten Abfrage |
| Übersicht | Tabelle aller Geräte für die Visualisierung (abschaltbar) |
| Befehl | nur mit Freigabe: Jetzt prüfen / Alle Updates starten |

## Befehle für Skripte

```php
SFW_CheckAll($id);                      // alle Geräte prüfen
SFW_UpdateDevice($id, '192.168.1.50');  // Update für ein Gerät starten
SFW_UpdateSelected($id, '["192.168.1.50","192.168.1.51"]'); // Updates für mehrere Geräte nacheinander starten
SFW_UpdateAll($id);                     // alle verfügbaren Updates nacheinander starten, liefert die Anzahl
SFW_Discover($id);                      // Gerätesuche (trägt nur ins offene Formular ein)
SFW_SetAutoUpdate($id, '["192.168.1.50"]', 'stable'); // Auto-Update im Gerät: 'off', 'stable' oder 'beta'
SFW_AlignNames($id, '[]', 'device');   // Namen abgleichen: 'device' = in die Shellys, 'instance' = verknüpfte Instanzen umbenennen ('[]' = alle)
SFW_GetDevices($id);                    // Stand aller Geräte als JSON (name = angezeigter Name, deviceName = Name im Gerät, instance = verknüpfte Instanz, password = Weboberfläche mit Passwort geschützt, namePending = vorgemerkter Name)
SFW_GetHistory($id);                    // Update-Verlauf als JSON (neueste zuerst); by: module, chain (Folge-Update), external (nicht über das Modul)
```

## Hinweise

- Während eines Updates startet das Gerät neu; ob ein Relais dabei seinen Zustand behält, hängt von der Einstellung im Gerät ab.
- Es wird nur die stabile Firmware angeboten, keine Beta-Versionen.
- Die Passwörter liegen wie alle Einstellungen in der Symcon-Konfiguration.

## Lizenz

CC BY-NC-SA 4.0 – Peter Chrisben

Shelly ist eine Marke ihres jeweiligen Inhabers. ShellyFWCheck ist ein privates Projekt und steht in keiner Verbindung zum Hersteller.

## Sprache / Language

Das Modul gibt es auf Deutsch und Englisch – Symcon wählt die Sprache von selbst. Variablen behalten den Namen aus der Sprache, in der die Instanz angelegt wurde.

English documentation: [README.en.md](README.en.md)
