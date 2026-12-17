# Changelog

## Version 1.0

### Build 45 (17.12.2026)

#### Geändert
- Dialog „Name & Instanz“: Der Knopf zum Öffnen der verknüpften Instanz steht direkt im Dialog („…“ öffnen), nicht mehr im zugeklappten Abschnitt – sichtbar nur mit Verknüpfung.
- Der Abschnitt heißt mit Verknüpfung „Verknüpft mit …“, ohne „Symcon-Instanz verknüpfen – keine“.

### Build 44 (17.12.2026)

#### Geändert
- Die Übersicht, die Geräteliste und der Update-Verlauf sind so hoch wie ihr Inhalt (bis 40 Geräte bzw. 20 Verlaufs-Einträge) – kein zweites Scrollen in der Liste mehr.
- „Alle Erledigt-Meldungen leeren“ steht oben bei den Knöpfen für alle Geräte; „Verknüpfte Instanz öffnen“ steht allein unter der Liste (die beiden Knöpfe klebten aneinander).

### Build 43 (17.12.2026)

#### Geändert
- **Formular aufgeräumt – die Funktionen bleiben, nur der Platz ändert sich:**
  - Über der Übersicht stehen nur noch „Jetzt prüfen“ und „Alle Updates starten“.
  - Alles, was mit den Haken arbeitet, steht in einer Zeile unter der Liste: „Für die angehakten Geräte: Aktualisieren, Name & Instanz …, Auto-Update aus, Auto-Update Stable, Erledigtes leeren“. Daneben „Verknüpfte Instanz öffnen“ und „Alle Erledigt-Meldungen leeren“.
  - „Geräte im Netzwerk suchen“ sitzt im Abschnitt „Geräte verwalten“, direkt über der Geräteliste; das Ergebnis der Suche steht auch dort.
  - Die Push-Nachricht hat einen eigenen Abschnitt als letzten der Einstellungen, mit „Test-Nachricht senden“ direkt am Feld. Der bisherige Abschnitt heißt „Prüfung und Anzeige“.
  - Die Titel der Abschnitte zeigen den aktuellen Stand hinter einem Bindestrich, z. B. „Geräte verwalten – 19 Geräte, davon 4 Batterie“, „Push-Nachricht – an (Name der Visualisierung)“, „Update-Verlauf – 7 Einträge“.

### Build 42 (13.12.2026)

#### Neu
- Übersicht mit Spalte **„Instanz“** (Name der verknüpften Symcon-Instanz). Ein Klick darauf stellt den Knopf **„Verknüpfte Instanz öffnen“** unter der Liste auf diese Instanz – der Knopf springt direkt hin, ohne Umweg über den Dialog.

### Build 41 (13.12.2026)

#### Geändert
- „Erledigt-Meldungen anzeigen für“ steht standardmäßig auf **dauerhaft** – so, wie es bisher war. Wer die Meldungen nach 1 Stunde / 1 Tag / 1 Woche loswerden will, stellt es um; von Hand leeren geht jederzeit.

#### Behoben
- Nach dem Update auf Build 40 waren alle „Aktualisiert“-Meldungen sofort weg. Meldungen aus älteren Builds bekommen jetzt beim Modul-Update den Zeitpunkt „jetzt“ – wird später eine Zeit eingestellt, laufen sie ab dann ab.

### Build 40 (13.12.2026)

#### Neu
- **Erledigt-Meldungen laufen ab:** „Aktualisiert (von …)“ und „Name geändert“ verschwinden nach einer einstellbaren Zeit aus der Übersicht (und der Variable „Übersicht“). Einstellung unter „Prüfung, Nachricht und Anzeige“: **Erledigt-Meldungen anzeigen für** 1 Stunde / 1 Tag / 1 Woche / dauerhaft (Standard seit Build 41: dauerhaft). Meldungen aus älteren Builds: siehe Build 41. Der Update-Verlauf behält alles.
- **Erledigt-Meldungen leeren** unter der Übersicht: „Ausgewählte“ (angehakte Geräte) oder „Alle“.
- Batteriegeräte: Ein vorgemerkter Name steht mit Namen im Status („Name „…“ vorgemerkt“, Zeile blau); nach dem Aufwachen steht dort „Name geändert (Uhrzeit)“ (grün).

### Build 39 (13.12.2026)

#### Geändert
- Dialog „Name & Instanz“: Schalter **„Shelly umbenennen“** ist standardmäßig **aus** – so überschreibt niemand versehentlich Namen im Gerät. Die Zeile darüber sagt, was gerade gilt („Der Name gilt nur in diesem Modul.“ / „Der Name wird im Shelly gespeichert und gilt überall.“), hinter dem Schalter steht, was das Umschalten bewirkt.
- Zweiter Schalter heißt „Symcon-Instanz umbenennen“. „Name der Instanz übernehmen“ schaltet „Shelly umbenennen“ nicht mehr von selbst ein.
- **Eine verknüpfte Symcon-Instanz ändert den angezeigten Namen nicht mehr.** Angezeigt wird der Name nur im Modul, sonst der Name aus dem Shelly; der Instanzname kommt nur über „Name der Instanz übernehmen“ ins Feld. Verknüpfungen aus Build 32–35 behalten ihre Anzeige: Der Instanzname wird beim Update einmalig als Name nur im Modul gemerkt (folgt späterem Umbenennen der Instanz nicht mehr).
- Die Zusammenfassung nach dem Dialog nennt auch geänderte Verknüpfungen.

#### Behoben
- Instanz nur verknüpft (ohne ihren Namen zu übernehmen): In der Übersicht stand trotzdem der Instanzname statt des Namens aus dem Shelly.

### Build 38 (13.12.2026)

#### Geändert
- Dialog „Name & Instanz“ klarer aufgebaut: oben **ein Namensfeld**, darunter **„Der Name gilt für“** mit zwei Haken – „den Shelly“ (aus = Name gilt nur in diesem Modul) und „die verknüpfte Symcon-Instanz“ (wird umbenannt). Das eigene Feld „Name nur in diesem Modul“ entfällt, die Möglichkeit bleibt über den Haken.
- Bereich „Symcon-Instanz verknüpfen“ zum Aufklappen, mit „Öffnen“ und neu **„Name der Instanz übernehmen“** (setzt den Instanznamen ins Namensfeld).

### Build 37 (13.12.2026)

#### Geändert
- Alles rund um Namen in **einem Dialog „Name & Instanz“**: Klick auf den Namen in der Übersicht (ein Gerät) oder Knopf „Name & Instanz …“ für die angehakten Geräte nacheinander. Felder: **Name im Shelly** (wird geschrieben, bei schlafenden Batteriegeräten vorgemerkt), **Name nur in diesem Modul** (optional), **Symcon-Instanz** mit „Öffnen“ und Haken „Instanz genauso benennen“.
- Name nur im Modul und Verknüpfung gelten sofort (ohne „Änderungen übernehmen“) und hängen an der Geräte-ID statt an der IP-Adresse. Bestehende Einträge aus der Geräteliste werden beim Update übernommen.
- „Geräte verwalten“ ohne die Spalten „Eigener Name“ und „Symcon-Instanz“; die Spalte „Name“ zeigt den angezeigten Namen. Der Knopf „Symcon-Instanz öffnen“ unter der Übersicht entfällt („Öffnen“ steht im Dialog).
- Nach dem letzten Gerät lädt das Formular neu – Übersicht und Geräteliste zeigen sofort die neuen Namen, oben eine kurze Zusammenfassung.

### Build 36 (13.12.2026)

#### Geändert
- „Namen abgleichen“ schlanker: Statt Liste und Richtungsauswahl arbeitet das Fenster die **angehakten Geräte nacheinander** ab (wie „Ausgewählte aktualisieren“; ohne Haken nur ein Hinweis). Je Gerät: Name im Gerät, verknüpfte Instanz, Feld „Neuer Name“ und die Haken „In den Shelly schreiben“ / „Symcon-Instanz umbenennen“; „Übernehmen und weiter“ oder „Überspringen“, am Ende eine Zusammenfassung.

#### Neu
- Batteriegeräte: Ein Name lässt sich **vormerken** und wird beim nächsten Aufwachen ins Gerät geschrieben (Übersicht: „Name vorgemerkt“, Meldung im Log). Haken entfernen hebt die Vormerkung auf. `SFW_GetDevices` liefert `namePending`.

### Build 35 (13.12.2026)

#### Geändert
- „Namen abgleichen“: Die Liste zeigt je Gerät IP-Adresse, jetzigen Namen und in der Spalte **„Neuer Name“** den Vorschlag – dort lässt sich jeder Name eintragen oder ändern, auch für Geräte ohne eigenen Namen und ohne Verknüpfung (z. B. ein IR Controller ohne Namen). Übernommen wird, was in „Neuer Name“ steht.
- Knopf „Namen abgleichen …“ steht jetzt in der ersten Knopfreihe; „Symcon-Instanz öffnen“ wieder allein unter der Übersicht.

### Build 34 (13.12.2026)

#### Neu
- Knopf **„Namen abgleichen …“** unter der Übersicht mit Fenster: **„Namen in die Shellys schreiben“** (eigener Name oder Name der verknüpften Instanz wird Gerätename im Shelly, `Sys.SetConfig`) oder **„Symcon-Instanzen nach dem Shelly benennen“** (nur selbst verknüpfte Instanzen). Gilt für die angehakten Geräte, ohne Haken für alle; Vorschau „alt → neu“ mit Grund für übersprungene Geräte, geändert wird erst mit „Übernehmen“ und Rückfrage. Per Skript `SFW_AlignNames($id, $Hosts, 'device' | 'instance')`.

### Build 33 (01.12.2026)

#### Neu
- Übersicht: Spalte **„Passwort“** zeigt, ob die Weboberfläche eines Geräts mit Passwort geschützt ist („ja“ / „keins“); die Kopfzeile nennt die Anzahl der Geräte ohne Passwort (Forum, Bruno05). Gelesen wird das bei jeder Prüfung ohnehin (`auth_en`).
- `SFW_GetDevices` liefert zusätzlich `password` (true / false, null = noch unbekannt).

#### Dokumentation
- README: wie das Modul das Passwort speichert und überträgt.

### Build 32 (26.11.2026)

#### Neu
- Namen für Geräte, die im Shelly selbst keinen sprechenden Namen haben (Forum, RedRaz): Unter „Geräte verwalten“ gibt es die Spalten **„Eigener Name (nur im Modul)“** und **„Symcon-Instanz“**. Ein eigener Name ersetzt den Gerätenamen in Übersicht, Verlauf, Meldungen, Push-Nachricht und Tabelle; bei einer verknüpften Instanz wird deren Name gezeigt (eigener Name vor Instanzname vor Name im Gerät). Bleiben beide leer, gilt wie bisher der Name aus dem Gerät. Die Instanz wird nur gelesen und als Referenz angemeldet.
- Knopf **„Symcon-Instanz öffnen“** unter der Übersicht: Klick auf den Namen eines Geräts stellt ihn auf die verknüpfte Instanz.
- `SFW_GetDevices` liefert zusätzlich `deviceName` (Name im Gerät) und `instance` (verknüpfte Instanz).

#### Geändert
- Spalte „Name“ unter „Geräte verwalten“ heißt jetzt „Name im Gerät“. Hinweis unter der Liste: Der beste Weg bleibt, den Shelly in seiner Weboberfläche zu benennen.

### Build 31 (25.11.2026)

#### Neu
- Die Suche fragt jetzt immer auch das eigene Netz von Symcon Adresse für Adresse ab (je `.1` bis `.254`, höchstens vier Netze, ohne virtuelle Adapter wie Docker oder VPN). Damit werden auch Shellys gefunden, die sich bei der Netzwerksuche (mDNS) nicht melden – betraf mehrere Plus 2PM (Forum, lueralba und demel42). Ein Adressbereich für das eigene Netz muss nicht mehr eingetragen werden; ist er schon eingetragen, wird nicht doppelt gesucht.
- Zweiter Versuch mit mehr Geduld: Antwortet ein Gerät bei der Prüfung nicht, wird es in derselben Prüfung noch einmal gefragt (bis zu 12 Sekunden statt 5) – ebenso Geräte, die die Netzwerksuche meldet, die aber nicht gleich antworten. Batteriegeräte und Geräte mit laufendem Update sind ausgenommen (Forum, AKL: Plus 2PM zuerst „nicht erreichbar“).

#### Behoben
- Symcon 9.1 bricht lange Beschriftungen von Eingabefeldern um und legt sie über das Feld darüber. Drei Beschriftungen gekürzt (höchstens 38 Zeichen), die Erklärungen stehen jetzt als Hinweis darunter: „Automatisch prüfen alle (Stunden)“, „Push-Nachricht an Visualisierung“, „Pause zwischen Geräten (Sekunden)“. Einstellungen bleiben erhalten.

#### Dokumentation
- README: Suche im eigenen Netz beschrieben, Hinweis auf den Beta-Kanal entfernt (Modul ist seit 25.11.2026 im Stable-Kanal).

### Build 30 (19.11.2026)

#### Geändert
- Übersetzung so aufgebaut, wie Symcon es vorsieht (Hinweis von Dr. Niels im Forum): Texte im Modul und im Formular sind jetzt englisch, die deutschen Texte stehen in der Übersetzungsdatei. Für Nutzer ändert sich nichts – die Konsole zeigt das Modul in ihrer Sprache, Deutsch oder Englisch. Der Behelf aus Build 28 (deutscher Teil, der auf sich selbst zeigt) entfällt.

### Build 29 (19.11.2026)

#### Behoben
- Direkt nach einem Update lehnen manche Shellys das nächste kurz mit „Not committed“ ab – die neue Firmware ist noch nicht bestätigt (z. B. Mini Gen4). Das stand als Warnung im Meldungsfenster (Forum, power1625). Jetzt wartet das Modul ohne Warnung und startet das Folge-Update, sobald das Gerät bereit ist. Per Knopf gestartet, erscheint der Hinweis, es in ein bis zwei Minuten erneut zu versuchen.

### Build 28 (19.11.2026)

#### Behoben
- Sprachmix in der Web-Konsole (Browser): Knöpfe, Spaltenköpfe und einige Überschriften erschienen auf Englisch, der Rest auf Deutsch (Forum, norden und power1625). Die Übersetzungsdatei enthält jetzt auch einen deutschen Teil – eine deutsche Konsole findet ihre Sprache und weicht nicht mehr auf Englisch aus.

### Build 27 (18.11.2026)

#### Behoben
- Lief ein Update schon im Gerät (z. B. in der Weboberfläche gestartet) und wurde dann im Modul noch einmal angestoßen, stand im Verlauf „Modul“ und in der Meldung „Update gestartet“. Jetzt: Meldung „Update läuft bereits im Gerät – das Modul überwacht es.“ und im Verlauf „nicht über das Modul“. Überwachung, Zwischenschritte und Folge-Updates laufen wie gewohnt (am Plug M Gen3 getestet).

### Build 26 (18.11.2026)

#### Behoben
- Zweistufige Updates, bei denen das Gerät nach dem Zwischenschritt von selbst weitermacht (Shelly 2.2.0 auf dem Plug S Gen3): Das Modul stieß den nächsten Schritt noch einmal an, das Gerät antwortete „Already in progress“, und das Modul brach die Überwachung ab. Das Update lief trotzdem durch, stand aber im Verlauf als „nicht über das Modul“, dazu zwei Warnungen (Forum, demel42). „Already in progress“ heißt jetzt: Update läuft, weiter warten.
- Dasselbe beim Start per Knopf, Folge-Update oder Wach-Signal: Aktualisiert das Gerät schon, überwacht das Modul das laufende Update, statt einen Fehler zu melden.

### Build 25 (18.11.2026)

#### Neu
- Ganz unten im Formular steht die installierte Version des Moduls (z. B. „Shelly Firmware-Check 1.0 (Build 25)“).

#### Geändert
- Update-Verlauf: „Gerät selbst / von außen“ heißt jetzt „nicht über das Modul“ – eindeutiger, es war nie „manuell“ gemeint (Forum, demel42).

### Build 24 (18.11.2026)

#### Behoben
- Wurde ein Update gestartet, während gerade eine Abfrage lief (z. B. die minütliche Kontrolle eines anderen laufenden Updates), überschrieb die Abfrage beim Speichern den Start-Merker. Das Update lief trotzdem, erschien im Verlauf aber als „Gerät selbst / von außen“ (Forum, demel42). Jetzt führt das Modul beim Speichern zusammen, was inzwischen geändert wurde.
- Mehrere Update-Anforderungen kurz nacheinander: Eine neue Anforderung ersetzte die noch wartenden Geräte der vorigen – die fielen still heraus. Jetzt werden neue Geräte hinten angehängt, der eingestellte Abstand bleibt.

### Build 23 (18.11.2026)

#### Geändert
- Kürzere Texte in der Status-Spalte, damit sie auch auf dem Tablet ganz lesbar sind (Wunsch aus dem Forum): z. B. „Update läuft (Folge-Update, Schritt 2, seit 18:40)“, „Vorgemerkt – startet beim Aufwachen“, „Schläft (wach 18:40)“, „Nicht bestätigt – bitte erneut starten“. Was schon in anderen Spalten steht (Version, Batteriegerät), wiederholt der Status nicht mehr.
- Zeitangaben im Status: von heute nur die Uhrzeit, sonst mit Datum.
- Hinweis unter der Übersicht ergänzt: Updates in mehreren Schritten dauern einige Minuten. Die Bedienhinweise („Haken heraus = abbrechen“) stehen nur noch dort, nicht mehr in jeder Zeile.

### Build 22 (17.11.2026)

#### Behoben
- Folge-Updates: Bot ein Gerät das nächste Update erst einige Minuten nach dem Neustart an (z. B. bei Shelly 2.2.0/2.2.1), wurde das Folge-Update verpasst. Jetzt sieht das Modul nach jedem abgeschlossenen Update noch 15 Minuten lang jede Minute nach und startet ein dann angebotenes Update automatisch.

#### Geändert
- Übersicht und Geräteliste: schmalere Spalten, damit der Status mehr Platz hat (Wunsch aus dem Forum, danke!).
- Beschriftung „Nach einem hier gestarteten Update gleich weiter …“ – Folge-Updates gelten nur für Updates, die über das Modul gestartet wurden. README ergänzt.

### Build 21 (17.11.2026)

#### Behoben
- Gerätesuche zählte Einträge der Netzwerksuche statt Geräte: veraltete Einträge, mehrere Namen oder Adressen eines Geräts ergaben z. B. „34 gefunden“ bei 22 Shellys. Jetzt wird jede gefundene Adresse direkt gefragt und jedes Gerät nach seiner ID einmal gezählt; Gen1-Geräte werden genannt.
- Die Suche fragte den Dienst `_http._tcp` nur, wenn `_shelly._tcp` gar nichts lieferte, und nahm je Eintrag nur die erste Adresse – Geräte, die sich nur dort melden, fehlten. Jetzt werden beide Dienste und alle IPv4-Adressen genutzt.

#### Geändert
- Fehlt nach der Suche ein Gerät, nennt die Ergebniszeile den Weg: das eigene Netz als Adressbereich eintragen – dann wird jede Adresse direkt gefragt. Beschriftung „Adressbereiche durchsuchen“ und README entsprechend. (Rückmeldung aus dem Forum, danke!)

### Build 20 (17.11.2026)

#### Behoben
- Mehrere Batteriegeräte, die kurz nacheinander aufwachen (z. B. per Taste im Abstand von 1–2 Sekunden geweckt): Das nächste Gerät wartet jetzt, bis die Abfrage des vorigen fertig ist, statt erst 2 Sekunden später einen neuen Versuch zu starten – da schlief es meist schon wieder. Läuft gerade die große Abfrage aller Geräte, wird bis zu 10 Sekunden nach dem Aufwachen im Sekundentakt nachgefasst; danach bleibt das Gerät vorgemerkt.
- Ein Wach-Signal konnte verloren gehen, wenn mehrere Geräte in ungünstiger Reihenfolge aufwachten.

#### Dokumentation
- README: Tipp für mehrere Batteriegeräte (erst alle vormerken, dann nacheinander wecken).

### Build 19 (17.11.2026)

#### Behoben
- Nach dem Vormerken bzw. Start eines Batteriegeräts blieb der Haken nach dem Update stehen. Vorgemerkte Geräte werden jetzt aus der Auswahl genommen – ihr Haken zeigt nur noch die Vormerkung.
- Der Titel „Update-Verlauf (n)“ zählte neue Einträge erst nach dem Neuöffnen des Formulars mit.

#### Dokumentation
- Shelly Flood Gen4 bestätigt: von Hand eingetragen, noch nie wach gewesen, vorgemerkt – per Taste geweckt, in einer Sekunde erkannt, geprüft und aktualisiert (1.7.99 → 2.0.3).

### Build 18 (17.11.2026)

#### Geändert
- Ein Batteriegerät, das noch nie wach war (z. B. gerade von Hand eingetragen), lässt sich in der Übersicht auswählen und vormerken. Beim ersten Aufwachen erkennt das Modul das Gerät, fragt nach einem Update und startet es gleich. Stellt sich ein Gen1-Gerät heraus, wird die Vormerkung verworfen.
- Vorgemerkte Batteriegeräte behalten in der Übersicht ihren Haken (blau). Haken herausnehmen hebt die Vormerkung sofort auf – ohne „Änderungen übernehmen“. Status-Text und Hinweis unter der Übersicht sagen das.

### Build 17 (16.11.2026)

#### Geändert
- Batteriegeräte werden beim Aufwachen direkt nach einem Update gefragt – an echten Shelly H&T beantwortet das Gerät die Abfrage in unter einer Sekunde. Damit ist der Update-Stand verlässlich; vorgemerkte Updates starten gleich danach, ohne Fehlversuch (der H&T lehnt den Update-Befehl ohne vorherige Abfrage ab).
- Ein aktualisiertes Batteriegerät zeigt weiter „Aktualisiert (vorher …) – schläft“ (grün), auch wenn es wieder eingeschlafen ist.

#### Dokumentation
- Batteriegeräte an drei echten Shelly H&T Gen3 bestätigt: Wach-Signal, Vormerken und Update beim Aufwachen (1.7.1 → 2.0.3).

### Build 16 (16.11.2026)

#### Geändert
- Vorgemerkte Batteriegeräte bekommen beim Aufwachen sofort den Update-Befehl (vorher erst eine Abfrage). Lehnt das Gerät ab, fragt das Modul nach und startet ein vorhandenes Update gleich danach.
- Update für Batteriegeräte wird auch aus Geräten gleichen Modells abgeleitet (z. B. ein anderer H&T läuft schon mit neuerer Firmware).

#### Behoben
- Batteriegerät wurde nach dem Aufwachen als „Aktuell“ gezeigt, obwohl ein Update existiert: Das Gerät meldet direkt nach dem Aufwachen keine Updates. Jetzt „Kein Update gemeldet (Batteriegerät – Angabe unsicher)“, wenn nichts bekannt ist.

### Build 15 (16.11.2026)

#### Geändert
- Schlafendes Batteriegerät mit Haken + „Ausgewählte aktualisieren“ wird jetzt auch vorgemerkt, wenn das Modul noch kein Update kennt: Beim Aufwachen sieht es nach und startet ein vorhandenes Update sofort; ist das Gerät aktuell, ist die Vormerkung erledigt. Bisher kam „kein Update verfügbar“. „Alle Updates starten“ merkt weiterhin nur Geräte mit bekanntem Update vor.

### Build 14 (16.11.2026)

#### Neu
- Batteriegeräte (z. B. Shelly H&T): Spalte „Wach-Signal“ in „Geräte verwalten“. Wird die gewählte Variable aktualisiert (z. B. die Temperatur aus dem Shelly-Modul), fragt das Modul sofort nur dieses Gerät ab.
- Updates für schlafende Batteriegeräte werden vorgemerkt und starten beim nächsten Aufwachen von selbst.

#### Geändert
- Batteriegeräte werden nur noch kurz nach dem im Gerät gemerkten Update gefragt (statt der langen Abfrage beim Hersteller) – so reicht die kurze Wachzeit.
- Ein schlafendes Batteriegerät mit bekanntem Update wird gelb mit „Schläft – Update auf … verfügbar“ gezeigt und zählt bei „Updates verfügbar“ mit.
- Nach einem Update wartet das Modul bei Batteriegeräten bis zu 24 Stunden auf die Bestätigung beim Aufwachen.
- `SFW_GetDevices` liefert zusätzlich `battery` und `pending`.

#### Behoben
- Batteriegerät, das nach der ersten Antwort sofort wieder einschlief, wurde rot als „Nicht erreichbar“ gezeigt.

### Build 13 (16.11.2026)

#### Behoben
- Haken „Bedienung aus der Visualisierung freigeben“: „Änderungen übernehmen“ brach mit „Der Eintrag im Parameter OPTIONS enthält unbekannte Unterparameter“ ab, die Variable „Befehl“ wurde nicht angelegt. Die Auswahl-Optionen enthalten jetzt nur noch die Angaben, die Symcon für eine Aufzählung kennt. (Gemeldet im Forum, danke!)

### Build 12 (16.11.2026)

#### Neu
- Englische Übersetzung: Formular, Meldungen, Status-Texte, Tabelle, Push-Nachricht und Variablennamen erscheinen auf Englisch, wenn Symcon auf Englisch läuft. Auf Deutsch ändert sich nichts.

#### Geändert
- `SFW_GetHistory` liefert den Auslöser (`by`) jetzt als festes Kürzel: `module`, `chain` (Folge-Update) oder `external` (Gerät selbst / von außen). Im Formular steht weiterhin der Text. Ältere Einträge behalten ihren Text.

### Build 11 (16.11.2026)

#### Neu
- Suche in weiteren Netzen: Liste „Weitere Netze durchsuchen“ unter „Geräte verwalten“ (Von / Bis / Bezeichnung, höchstens 1024 Adressen je Zeile). „Geräte im Netzwerk suchen“ durchsucht damit zusätzlich diese Adressbereiche.
- Batteriegeräte: Haken „Batterie“ je Gerät – Anzeige „Schläft“ statt „Nicht erreichbar“, zählt nicht als Fehler.
- Update-Verlauf: die letzten 50 Versionswechsel im Formular, auch solche, die das Gerät selbst oder die Weboberfläche ausgelöst hat. Für Skripte: `SFW_GetHistory`.
- Bedienung aus der Visualisierung: Variable „Befehl“ (Jetzt prüfen / Alle Updates starten), nur mit Freigabe im Formular.

### Build 10 (16.11.2026)

#### Geändert
- Einstellungen im Formular nach Thema getrennt: „Prüfung, Nachricht und Anzeige“ (Abstand der Prüfung, Push-Nachricht, Tabelle) und „Updates“ (Folge-Updates, Pause zwischen den Geräten). Die Titel zeigen den aktuellen Stand.

### Build 9 (16.11.2026)

#### Neu
- Folge-Updates: Bietet ein Gerät direkt nach einem Update das nächste an, macht das Modul von selbst weiter bis zur neuesten Version (höchstens fünf hintereinander). Einstellung „Nach einem Update gleich weiter …“ unter „Abfrage und Anzeige“, Standard an.
- Push-Nachricht bei neu gefundenem Update an eine wählbare Kachel-Visualisierung; ohne Auswahl keine Nachricht. Knopf „Test-Nachricht senden“.

### Build 8 (16.11.2026)

#### Neu
- Auto-Update im Gerät umstellen: Haken setzen, dann „Aus“ oder „Stable (täglich 0 Uhr)“. Bisherige Update-Zeitpläne des Geräts werden dabei entfernt, andere Zeitpläne bleiben unberührt. Für Skripte: `SFW_SetAutoUpdate($id, $Hosts, $Mode)`.

#### Geändert
- Haken in der Spalte „Auswahl“ lassen sich jetzt bei allen erreichbaren Geräten setzen (für das Auto-Update); „Ausgewählte aktualisieren“ startet weiterhin nur Geräte mit verfügbarem Update.

#### Behoben
- Spalte „Auto-Update“ zeigte „Beta (pausiert)“, obwohl im Gerät ein eingeschalteter Beta-Zeitplan lag: In manchen Geräten liegen abgeschaltete alte Einträge, ausgewertet wurde der erste statt des eingeschalteten.

### Build 7 (16.11.2026)

#### Neu
- Spalte „Auto-Update“ in der Übersicht und in der Tabelle: zeigt, ob im Gerät das automatische Firmware-Update eingeschaltet ist (Aus / Stable / Beta). Nur Anzeige; `SFW_GetDevices` liefert zusätzlich `autoUpdate` und `autoUpdateSchedule`.

### Build 6 (16.11.2026)

#### Neu
- Mehrstufige Updates: Erledigt ein Gerät nach dem Start nur einen Zwischenschritt (Neustart, meldet aber weiter die alte Version), erkennt das Modul das und stößt das Update nach etwa einer Minute selbst erneut an (höchstens 4 Anstöße). Im Status steht dann „Schritt 2“.

#### Geändert
- Status während eines Updates zeigt nach 3 Minuten, dass das Gerät noch die alte Version meldet (Updates in mehreren Schritten dauern länger).
- Wird ein Update nach 15 Minuten nicht bestätigt, steht in der Zeile klar, was zu tun ist (erneut starten oder in der Weboberfläche nachsehen).

### Build 5 (16.11.2026)

#### Neu
- „Jetzt prüfen“ meldet unter den Knöpfen „Abfrage läuft …“ und danach das Ergebnis (Anzahl Geräte, Updates, nicht erreichbar).

#### Geändert
- Abfrage schneller: Geräte mit und ohne Passwort werden jetzt in einer gemeinsamen Runde geprüft (vorher nacheinander, an 11 Geräten ca. 23 Sekunden).
- Nach einem bestätigten Update wird sofort geprüft, ob das Gerät ein weiteres Update anbietet (Shelly aktualisiert teils in Stufen) – Status „Weiteres Update verfügbar“.
- Wartezeit je Gerät bei der Update-Abfrage von 20 auf 45 Sekunden erhöht (die Geräte fragen selbst beim Hersteller nach und brauchen teils über 15 Sekunden).

### Build 4 (16.11.2026)

#### Neu
- Klick auf die IP-Adresse in der Übersicht öffnet die Weboberfläche des Geräts.

### Build 3 (16.11.2026)

#### Neu
- Übersicht mit Spalte „Auswahl“: Haken bei den Geräten setzen, die aktualisiert werden sollen, dann „Ausgewählte aktualisieren“. Haken gibt es nur bei Geräten mit verfügbarem Update.
- `SFW_UpdateSelected($id, $Hosts)` für Skripte.

#### Geändert
- Knopf „Markiertes Gerät aktualisieren“ entfällt (ersetzt durch die Auswahl mit Haken).

### Build 2 (16.11.2026)

#### Geändert
- Formular aufgeteilt: Einstellungen unter „Geräte verwalten“ (Aktiv, IP-Adresse, Passwort), der aktuelle Stand in einer eigenen „Übersicht“ bei den Knöpfen.
- Gerätesuche zeigt sofort „Suche läuft …“ und klappt „Geräte verwalten“ mit den Funden auf.
- Überblickszeile erklärt bei leerer Liste, warum die Instanz inaktiv ist.

#### Behoben
- Nach jeder Abfrage erschien „Die Instanz hat noch ungespeicherte Änderungen“, obwohl nichts geändert wurde.
- „Markiertes Gerät aktualisieren“ brach mit „Undefined variable $Devices“ ab: Knöpfe können nur auf Listen im selben Formularbereich zugreifen – die Übersicht liegt jetzt bei den Knöpfen.
- Überblickszeile zeigte vor der ersten Abfrage „alle aktuell“; Geräte mit Fehler (z. B. Passwort falsch) werden jetzt mitgezählt.

### Build 1 (16.11.2026)

#### Neu
- Erste Version: Firmware-Übersicht für Shelly-Geräte ab Gen2 (Plus, Pro, Mini, Gen3, Gen4) – installierte und verfügbare Version je Gerät, lokal ohne Cloud-Konto.
- Updates auf Knopfdruck: einzeln (markierte Zeile) oder alle nacheinander mit einstellbarer Pause; danach wird geprüft, ob die neue Version läuft.
- Gerätesuche im Netzwerk (mDNS) und Eintrag von Hand per IP-Adresse.
- Passwortschutz: Master-Passwort für alle Geräte, je Gerät wahlweise ein eigenes Passwort (Digest-Anmeldung SHA-256).
- Variablen: Updates verfügbar, Geräte, Nicht erreichbar, Geräte mit Update, Letzte Prüfung, Übersicht (Tabelle).
- Automatische Prüfung im einstellbaren Abstand (Standard 24 Stunden). Updates starten nie von selbst.
