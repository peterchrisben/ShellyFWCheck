<?php

declare(strict_types=1);

/*
 * ShellyFWCheck – Firmware-Übersicht und Updates für Shelly-Geräte (Gen2 und neuer)
 * Autor: Peter Chrisben · Lizenz: CC BY-NC-SA 4.0
 *
 * Alle Abfragen laufen lokal über die HTTP-Schnittstelle der Geräte (/shelly und /rpc).
 * Passwortgeschützte Geräte werden per Digest-Anmeldung (SHA-256, Benutzer „admin“) angesprochen.
 */
class ShellyFWCheck extends IPSModule
{
    private const DNSSD_GUID = '{780B2D48-916C-4D59-AD35-5A429B2355A5}';
    private const LIST_ROWS_MAX = 40;   // höchstens so viele Zeilen zeigt eine Liste ohne eigenes Scrollen
    private const LIBRARY_ID = '{8DB7749D-A1DB-42A4-9EC0-30CA557C88B8}';   // eigene Bibliothek (library.json) – für die Versionsangabe im Formular
    private const VERIFY_SECONDS = 60;      // Abstand der Kontrollabfragen nach einem Update
    private const VERIFY_MAX = 900;         // so lange (Sekunden) wird auf die neue Version gewartet
    private const MAX_STEPS = 4;            // höchstens so viele Anstöße je Update (mehrstufige Updates)
    private const MAX_CHAIN = 5;            // höchstens so viele Folge-Updates hintereinander
    private const SCAN_MAX = 1024;          // höchstens so viele Adressen je Suchbereich
    private const OWN_NETS_MAX = 4;         // höchstens so viele eigene Netze (je .1–.254) durchsucht die Suche automatisch
    private const SLOW_TIMEOUT = 12;        // zweiter Versuch bei Geräten ohne Antwort: Sekunden gesamt …
    private const SLOW_CONNECT_MS = 8000;   // … und Millisekunden für den Verbindungsaufbau
    private const HISTORY_MAX = 50;         // so viele Einträge behält der Update-Verlauf
    private const CHAIN_WINDOW = 900;          // so lange nach einem Update auf ein Folge-Update warten (Sekunden)
    private const BATTERY_VERIFY_MAX = 86400; // Batteriegeräte: so lange wird auf die Bestätigung beim Aufwachen gewartet

    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyString('MasterPassword', '');
        $this->RegisterPropertyString('Devices', '[]');
        $this->RegisterPropertyInteger('CheckInterval', 24);
        $this->RegisterPropertyInteger('UpdateGap', 20);
        $this->RegisterPropertyBoolean('ShowTable', true);
        $this->RegisterPropertyInteger('DoneKeep', 0);   // Stunden, 0 = dauerhaft (Standard – so war es immer)
        $this->RegisterPropertyBoolean('ContinueUpdates', true);
        $this->RegisterPropertyInteger('NotifyVisu', 0);
        $this->RegisterPropertyString('ScanRanges', '[]');
        $this->RegisterPropertyBoolean('VisuCommands', false);
        $this->RegisterAttributeString('History', '[]');

        $this->RegisterAttributeString('State', '{}');
        // Name nur im Modul und verknüpfte Symcon-Instanz je Gerät (Dialog „Name & Instanz“) – gilt sofort, ohne „Änderungen übernehmen“
        $this->RegisterAttributeString('Names', '{}');
        $this->RegisterAttributeInteger('LastCheck', 0);

        $this->RegisterTimer('Check', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'TimerCheck\', \'\');');
        $this->RegisterTimer('Queue', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'TimerQueue\', \'\');');
        $this->RegisterTimer('Verify', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'TimerVerify\', \'\');');
        $this->RegisterTimer('Wake', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'TimerWake\', \'\');');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }

        $plain = ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION];
        $this->RegisterVariableInteger('UpdatesAvailable', $this->Translate('Updates available'), $plain, 10);
        $this->RegisterVariableInteger('DevicesTotal', $this->Translate('Devices'), $plain, 20);
        $this->RegisterVariableInteger('DevicesOffline', $this->Translate('Not reachable'), $plain, 30);
        $this->RegisterVariableString('UpdateNames', $this->Translate('Devices with update'), $plain, 40);
        $this->RegisterVariableString('LastCheck', $this->Translate('Last check'), $plain, 50);
        $this->MaintainVariable('Table', $this->Translate('Overview'), VARIABLETYPE_STRING, '~HTMLBox', 60, $this->ReadPropertyBoolean('ShowTable'));

        // Bedienung aus der Visualisierung – nur mit ausdrücklicher Freigabe im Formular
        // Aufzählung kennt je Option nur Value, Caption, IconActive, IconValue, Color – weitere Schlüssel lösen beim Übernehmen eine Warnung aus
        $option = static fn (int $value, string $caption): array => ['Value' => $value, 'Caption' => $caption, 'IconActive' => false, 'IconValue' => '', 'Color' => -1];
        $commands = $this->ReadPropertyBoolean('VisuCommands');
        $this->MaintainVariable('Command', $this->Translate('Command'), VARIABLETYPE_INTEGER, [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'OPTIONS'      => json_encode([$option(1, $this->Translate('Check now')), $option(2, $this->Translate('Start all updates'))])
        ], 5, $commands);
        if ($commands) {
            $this->EnableAction('Command');
        }

        $this->MigrateNames();
        $this->StampDone();
        $wake = $this->SyncReferences();
        // Wach-Signal: wird die Variable aktualisiert, ist das Batteriegerät gerade wach
        foreach ($this->GetMessageList() as $sender => $messages) {
            if (in_array(VM_UPDATE, $messages, true) && !in_array((int) $sender, $wake, true)) {
                $this->UnregisterMessage((int) $sender, VM_UPDATE);
            }
        }
        foreach (array_unique($wake) as $var) {
            if (IPS_VariableExists($var)) {
                $this->RegisterMessage($var, VM_UPDATE);
            }
        }
        $this->SetBuffer('WakeHosts', '[]');

        // Merker von Geräten entfernen, die nicht mehr in der Liste stehen
        $state = $this->ReadState();
        $keys = [];
        foreach ($this->DeviceRows() as $row) {
            $keys[$this->HostKey($row['Host'])] = true;
        }
        $pruned = array_intersect_key($state, $keys);
        foreach ($this->DeviceRows() as $row) {
            $k = $this->HostKey($row['Host']);
            if (isset($pruned[$k]) && $pruned[$k]['pending'] && (!$row['Battery'] || !$row['Active'])) {
                $pruned[$k]['pending'] = false;
            }
        }
        if ($pruned !== $state) {
            $this->SaveState($state, $pruned);
        }
        $this->SetBuffer('Queue', '[]');
        $this->SetBuffer('Selected', '[]');
        $this->SetTimerInterval('Queue', 0);

        $active = $this->ActiveRows();
        if (count($active) === 0) {
            $this->SetTimerInterval('Check', 0);
            $this->SetTimerInterval('Verify', 0);
            $this->PublishValues();
            $this->SetStatusIfChanged(104);
            return;
        }
        $hours = max(0, $this->ReadPropertyInteger('CheckInterval'));
        $this->SetTimerInterval('Check', $hours * 3600 * 1000);
        $this->SetTimerInterval('Verify', 3000);   // gleich einmal abfragen (läuft außerhalb von ApplyChanges)
        $this->PublishValues();
        $this->SetStatusIfChanged(102);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
        } elseif ($Message === VM_UPDATE) {
            $this->WakeUp((int) $SenderID);
        }
    }

    /**
     * Wach-Signal eines Batteriegeräts: Abfrage nur dieses Geräts kurz danach (nicht hier im Thread des Absenders).
     * Mehrere Werte kommen beim Aufwachen fast gleichzeitig – je Gerät höchstens eine Abfrage pro WakeGap().
     */
    private function WakeUp(int $varID): void
    {
        $seen = json_decode($this->GetBuffer('WakeSeen'), true);
        $seen = is_array($seen) ? $seen : [];
        $hosts = json_decode($this->GetBuffer('WakeHosts'), true);
        $hosts = is_array($hosts) ? $hosts : [];
        $now = time();
        foreach ($this->ActiveRows() as $row) {
            if (!$row['Battery'] || $row['WakeVar'] !== $varID) {
                continue;
            }
            $k = $this->HostKey($row['Host']);
            if ($now - (int) ($seen[$k] ?? 0) < $this->WakeGap() || in_array($k, $hosts, true)) {
                continue;
            }
            $seen[$k] = $now;
            $hosts[] = $k;
            $this->SendDebug('Wach-Signal', $row['Host'] . ' (Variable ' . $varID . ')', 0);
        }
        $this->SetBuffer('WakeSeen', json_encode($seen));
        $this->SetBuffer('WakeHosts', json_encode($hosts));
        if (count($hosts) > 0) {
            $this->SetTimerInterval('Wake', 200);
        }
    }

    /**
     * Abfrage der gerade aufgewachten Batteriegeräte. Läuft noch die Abfrage eines anderen Geräts (dauert gut eine
     * Sekunde), wird darauf gewartet – ein Neuversuch käme zu spät, das Gerät ist nur rund 2 Sekunden wach.
     */
    private function WakeCheck(): void
    {
        $this->SetTimerInterval('Wake', 0);
        $hosts = json_decode($this->GetBuffer('WakeHosts'), true);
        $this->SetBuffer('WakeHosts', '[]');
        if (!is_array($hosts) || count($hosts) === 0) {
            return;
        }
        if ($this->RunCheck($hosts, true, 3000)) {
            return;
        }
        // Gerade läuft die große Abfrage aller Geräte: kurz danach noch einmal – aber nur, solange das Gerät
        // vielleicht noch wach ist. Sonst bleibt es vorgemerkt und kommt beim nächsten Aufwachen dran.
        $seen = json_decode($this->GetBuffer('WakeSeen'), true);
        $seen = is_array($seen) ? $seen : [];
        $hosts = array_filter($hosts, fn (string $k): bool => time() - (int) ($seen[$k] ?? 0) <= 10);
        $more = json_decode($this->GetBuffer('WakeHosts'), true);   // inzwischen dazugekommene behalten
        $hosts = array_values(array_unique(array_merge(is_array($more) ? $more : [], $hosts)));
        $this->SetBuffer('WakeHosts', json_encode($hosts));
        if (count($hosts) > 0) {
            $this->SetTimerInterval('Wake', 1000);
        }
    }

    /** Mindestabstand (Sekunden) zwischen zwei Abfragen desselben Batteriegeräts durch das Wach-Signal. */
    protected function WakeGap(): int
    {
        return 30;
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'TimerCheck':
            case 'CheckAll':
                $this->CheckAll();
                break;
            case 'TimerQueue':
                $this->WorkQueue();
                break;
            case 'TimerWake':
                $this->WakeCheck();
                break;
            case 'TimerVerify':
                $this->CheckAll();
                $this->SetTimerInterval('Verify', $this->UpdatesRunning() ? self::VERIFY_SECONDS * 1000 : 0);
                break;
            case 'UpdateAll':
                $this->UpdateAll();
                break;
            case 'Select':
                $this->SelectRows((string) $Value);
                break;
            case 'UpdateDevice':
                $this->UpdateDevice((string) $Value);
                break;
            case 'Command':
                // Variable „Befehl“ aus der Visualisierung; bleibt auf dem letzten Befehl stehen
                if (!$this->ReadPropertyBoolean('VisuCommands')) {
                    throw new Exception($this->T('Control from the visualization is not enabled in the form.'));
                }
                $this->SetValue('Command', (int) $Value);
                if ((int) $Value === 1) {
                    $this->CheckAll();
                } elseif ((int) $Value === 2) {
                    $this->UpdateAll();
                }
                break;
            case 'PickInstance':
                $this->PickInstance((string) $Value);
                break;
            case 'ClearDone':
                $this->ClearDone((string) $Value);
                break;
            case 'TestNotify':
                $ok = $this->Notify($this->T('Shelly firmware'), $this->T('Test: this is what the message for a new update looks like.'));
                $this->ShowResult($ok ? $this->T('Test message sent.') : ($this->ReadPropertyInteger('NotifyVisu') < 10000
                    ? $this->T('No visualization selected – select one above and press "Apply changes" first.')
                    : $this->T('The test message could not be sent – is a tile visualization selected? See the message log for details.')), 'NotifyResult');
                break;
            case 'Discover':
                $this->Discover();
                break;
            case 'NamesInstPick':
                $this->NamesInstFields((int) $Value, false);
                break;
            case 'NamesTake':
                $this->NamesTake((int) $Value);
                break;
            case 'NamesShellyToggle':
                $c = $this->NamesCurrent($this->NamesQueue());
                if ($c !== null) {
                    $this->NamesShellySwitch($c, (bool) $Value);
                }
                break;
            case 'NamesStart':
                $this->NamesStart((string) $Value);
                break;
            case 'NamesNext':
                $v = json_decode((string) $Value, true);
                $this->NamesNext(is_array($v) ? $v : []);
                break;
            case 'NamesSkip':
                $this->NamesAdvance($this->T('skipped'));
                break;
            default:
                throw new Exception('Invalid ident: ' . $Ident);
        }
    }

    public function GetConfigurationForm()
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $rows = $this->DeviceRows();
        $noSetup = count($rows) === 0 && $this->ReadPropertyString('MasterPassword') === '';
        $fill = [
            'Overview'      => ['caption' => $this->OverviewText()],
            'Devices'       => ['values' => $this->ConfigRows($rows), 'rowCount' => $this->ListRows(count($rows) + 1)],
            'History'       => ['values' => $this->HistoryRows(), 'rowCount' => $this->ListRows(count($this->HistoryRows()), 3, 20)],
            'PanelHistory'  => ['caption' => $this->HistoryTitle()],
            'Status'        => ['values' => $this->StatusRows($rows), 'rowCount' => $this->ListRows(count($this->StatusRows($rows)))],
            'PanelDevices'  => ['caption' => $this->DevicesTitle($rows), 'expanded' => count($rows) === 0],
            'PanelSettings' => ['caption' => $this->T('Check and display – %s', $this->SettingsSummary())],
            'PanelUpdates'  => ['caption' => $this->ReadPropertyBoolean('ContinueUpdates') ? $this->T('Updates – follow-up updates on') : $this->T('Updates – follow-up updates off')],
            'PanelNotify'   => ['caption' => $this->NotifyTitle()],
            'PanelPassword' => ['expanded' => $noSetup,
                'caption' => $this->ReadPropertyString('MasterPassword') !== '' ? $this->T('Password – master password set') : $this->T('Password – no master password')],
            'BuildInfo'     => ['caption' => $this->BuildText()],
            'Result'        => ['caption' => $this->TakePendingResult()]
        ];
        $this->FillForm($form['elements'], $fill);
        $this->FillForm($form['actions'], $fill);
        return json_encode($form);
    }

    // ------------------------------------------------------- Namen abgleichen

    /**
     * Namen abgleichen für die angehakten Geräte (leere Liste = alle).
     * $Direction 'device': angezeigter Name (eigener Name oder Name der verknüpften Instanz) wird Gerätename im Shelly.
     * $Direction 'instance': verknüpfte Symcon-Instanzen bekommen den Gerätenamen aus dem Shelly.
     * Instanznamen gehören dem Benutzer – geändert wird nur auf seinen ausdrücklichen Befehl (Knopf im Popup oder Skript)
     * und nur bei Instanzen, die er selbst verknüpft hat.
     * @return int Anzahl geänderter Namen
     */
    public function AlignNames(string $Hosts, string $Direction): int
    {
        return $this->ApplyNames($Hosts, $Direction, null);
    }

    /** @param array<string,string>|null $names Namen aus der Spalte „Neuer Name“ des Popups (IP-Adresse => Name), null = Vorschläge */
    private function ApplyNames(string $Hosts, string $Direction, ?array $names): int
    {
        $Direction = strtolower($Direction);
        if (!in_array($Direction, ['device', 'instance'], true)) {
            $this->ShowResult($this->T('Align names: unknown direction "%s".', $Direction));
            return 0;
        }
        $key = 'ShellyFWCheck' . $this->InstanceID . '_Check';
        if (!IPS_SemaphoreEnter($key, 60000)) {
            $this->ShowResult($this->T('A check is running right now – please try again in a moment.'));
            return 0;
        }
        try {
            $plan = $this->NamesPlan($Hosts, $Direction, $names);
            $done = 0;
            $failed = [];
            if ($Direction === 'device') {
                $calls = [];
                foreach ($plan as $k => $p) {
                    if ($p['todo']) {
                        $calls[$k] = ['host' => $p['row']['Host'], 'timeout' => 10, 'password' => $this->PasswordFor($p['row']), 'auth' => $p['e']['auth'],
                            'method' => 'Sys.SetConfig', 'params' => ['config' => ['device' => ['name' => $p['new']]]]];
                    }
                }
                if (count($calls) > 0) {
                    $state = $this->ReadState();
                    $orig = $state;
                    foreach ($this->RpcBatch($calls) as $k => $res) {
                        if ($res['ok']) {
                            $done++;
                            $state[$k]['devname'] = $plan[$k]['new'];
                            $state[$k]['name'] = $this->ShownName($plan[$k]['row'], $plan[$k]['new']);
                            $this->SendDebug('Namen', $plan[$k]['row']['Host'] . ': Gerätename → ' . $plan[$k]['new'], 0);
                        } else {
                            $failed[] = ($plan[$k]['e']['name'] !== '' ? $plan[$k]['e']['name'] : $plan[$k]['row']['Host']) . ' (' . ($res['err'] === 'offline' ? $this->T('not reachable') : $res['msg']) . ')';
                        }
                    }
                    $this->SaveState($orig, $state);
                }
            } else {
                foreach ($plan as $p) {
                    if ($p['todo']) {
                        IPS_SetName($p['row']['Instance'], $p['new']);
                        $done++;
                    }
                }
            }
            $text = $Direction === 'device'
                ? $this->T('%d device name(s) written to the Shellys.', $done)
                : $this->T('%d Symcon instance(s) renamed.', $done);
            if (count($failed) > 0) {
                $text .= ' ' . $this->T('Not changed: %s', implode(', ', $failed));
            }
            $this->LogMessage($text, KL_NOTIFY);
            $this->ShowResult($text);
            $this->RefreshForm();
            return $done;
        } finally {
            IPS_SemaphoreLeave($key);
        }
    }

    /**
     * Was beim Abgleich passiert, je Gerät: jetziger und neuer Name, ob geändert wird (todo), ob überhaupt geändert
     * werden könnte (can – dann ist „Neuer Name“ sinnvoll), sonst der Grund. $names: Eingaben aus dem Popup (IP => Name).
     * @return array<string,array{row:array,e:array,old:string,new:string,todo:bool,can:bool,note:string}>
     */
    private function NamesPlan(string $hosts, string $direction, ?array $names = null): array
    {
        $list = json_decode($hosts, true);
        $only = is_array($list) && count($list) > 0 ? array_map([$this, 'HostKey'], array_map('strval', $list)) : null;
        $typed = [];
        foreach ($names ?? [] as $host => $name) {
            $typed[$this->HostKey((string) $host)] = trim((string) $name);
        }
        $state = $this->ReadState();
        $plan = [];
        foreach ($this->ActiveRows() as $row) {
            $k = $this->HostKey($row['Host']);
            if ($only !== null && !in_array($k, $only, true)) {
                continue;
            }
            $e = $state[$k] ?? $this->EmptyEntry();
            $dev = $e['devname'] !== $e['id'] ? $e['devname'] : '';   // ohne Namen im Gerät steht dort die ID
            $inst = $row['Instance'] >= 10000 && IPS_InstanceExists($row['Instance']) ? $row['Instance'] : 0;
            $p = ['row' => $row, 'e' => $e, 'old' => '', 'new' => '', 'todo' => false, 'can' => false, 'note' => ''];
            if ($direction === 'device') {
                $p['old'] = $dev;
                $p['new'] = $typed[$k] ?? ($row['OwnName'] !== '' ? $row['OwnName'] : ($inst > 0 ? trim(IPS_GetName($inst)) : ''));
                if ($e['id'] === '' || $e['gen'] < 2) {
                    $p['note'] = $this->T('not checked yet');
                } elseif ($e['err'] === 'sleep') {
                    $p['note'] = $this->T('asleep – battery devices only answer when awake');
                } elseif (!$e['online']) {
                    $p['note'] = $this->T('not reachable');
                } else {
                    $p['can'] = true;
                }
            } else {
                $p['old'] = $inst > 0 ? IPS_GetName($inst) : '';
                $p['new'] = $typed[$k] ?? $dev;
                if ($inst === 0) {
                    $p['note'] = $this->T('no linked instance');
                } else {
                    $p['can'] = true;
                }
            }
            if ($p['can']) {
                if ($p['new'] === '') {
                    $p['note'] = $this->T('enter a name');
                } elseif ($p['new'] === $p['old']) {
                    $p['note'] = $this->T('already the same');
                } else {
                    $p['todo'] = true;
                    $p['note'] = $this->T('will be changed');
                }
            }
            $plan[$k] = $p;
        }
        return $plan;
    }

    // ---- Popup „Namen abgleichen“: angehakte Geräte nacheinander (wie „Ausgewählte aktualisieren“)

    /** Knopf „Namen abgleichen …“: angehakte Geräte merken und das Fenster mit dem ersten öffnen. */
    private function NamesStart(string $hosts): void
    {
        $list = json_decode($hosts, true);
        $wanted = is_array($list) ? array_map([$this, 'HostKey'], array_map('strval', $list)) : [];
        $keys = [];
        foreach ($this->ActiveRows() as $row) {
            $k = $this->HostKey($row['Host']);
            if (in_array($k, $wanted, true)) {
                $keys[] = $k;
            }
        }
        if (count($keys) === 0) {
            $this->ShowResult($this->T('Nothing selected – tick the "Select" column in the overview.'));
            return;
        }
        $this->SetBuffer('NamesQueue', json_encode(['keys' => $keys, 'pos' => 0, 'n' => ['written' => 0, 'scheduled' => 0, 'renamed' => 0, 'saved' => 0, 'linked' => 0, 'skipped' => 0]]));
        $this->UpdateFormField('NamesResult', 'caption', '');
        $this->NamesShow();
        $this->UpdateFormField('NamesPopup', 'visible', true);
    }

    private function NamesQueue(): array
    {
        $q = json_decode($this->GetBuffer('NamesQueue'), true);
        return is_array($q) && isset($q['keys'], $q['pos']) ? $q : ['keys' => [], 'pos' => 0, 'n' => []];
    }

    /** Aktuelles Gerät der Warteschlange: Zeile, Zustand, Name im Gerät, verknüpfte Instanz. */
    private function NamesCurrent(array $q): ?array
    {
        $k = $q['keys'][$q['pos']] ?? null;
        if ($k === null) {
            return null;
        }
        foreach ($this->ActiveRows() as $row) {
            if ($this->HostKey($row['Host']) === $k) {
                $e = $this->ReadState()[$k] ?? $this->EmptyEntry();
                $inst = $row['Instance'] >= 10000 && IPS_InstanceExists($row['Instance']) ? $row['Instance'] : 0;
                return ['k' => $k, 'row' => $row, 'e' => $e, 'dev' => $e['devname'] !== $e['id'] ? $e['devname'] : '', 'inst' => $inst,
                    'asleep' => $row['Battery'] && ($e['err'] === 'sleep' || !$e['online'])];
            }
        }
        return null;
    }

    /** Lässt sich der Name im Shelly jetzt schreiben (reachable) oder wenigstens vormerken (Batteriegerät schläft)? */
    private function NamesCan(array $c): array
    {
        $e = $c['e'];
        $reachable = $e['id'] !== '' && $e['gen'] >= 2 && $e['online'] && $e['err'] !== 'sleep';
        return [$reachable, $reachable || $c['asleep']];
    }

    /** Schalter „Shelly umbenennen“: dahinter steht, was das Umschalten bewirkt. */
    private function NamesShellyCaption(array $c, bool $on): string
    {
        [, $can] = $this->NamesCan($c);
        if (!$can) {
            return $this->T('Rename the Shelly (not reachable right now)');
        }
        if ($on) {
            return $this->T('Rename the Shelly (off = the name only applies in this module)');
        }
        return $c['asleep'] ? $this->T('Rename the Shelly (on = the name is saved in the device on wake-up)') : $this->T('Rename the Shelly (on = the name is saved in the device)');
    }

    /** Zeile über den Schaltern: was mit dem Namen gerade passiert. */
    private function NamesAppliesText(array $c, bool $on): string
    {
        if (!$on) {
            return $this->T('The name only applies in this module.');
        }
        return $c['asleep'] ? $this->T('The name is saved in the Shelly on wake-up and then applies everywhere.') : $this->T('The name is saved in the Shelly and applies everywhere.');
    }

    private function NamesShellySwitch(array $c, bool $on): void
    {
        $this->UpdateFormField('NamesToShelly', 'caption', $this->NamesShellyCaption($c, $on));
        $this->UpdateFormField('NamesApplies', 'caption', $this->NamesAppliesText($c, $on));
    }

    /** Felder rund um die verknüpfte Instanz: Öffnen, „Name der Instanz übernehmen“, Haken „Instanz umbenennen“, Überschrift. */
    private function NamesInstFields(int $inst, bool $hideRename): void
    {
        $inst = $inst >= 10000 && IPS_InstanceExists($inst) ? $inst : 0;
        // Öffnen-Knopf steht direkt im Dialog (nicht im zugeklappten Abschnitt) und nur, wenn eine Instanz verknüpft ist
        $this->UpdateFormField('NamesOpen', 'objectID', $inst);
        $this->UpdateFormField('NamesOpen', 'visible', $inst > 0);
        $this->UpdateFormField('NamesOpen', 'caption', $inst > 0 ? $this->T('Open "%s"', IPS_GetName($inst)) : $this->T('Open linked instance'));
        $this->UpdateFormField('NamesTakeButton', 'enabled', $inst > 0);
        $this->UpdateFormField('NamesToInst', 'visible', $inst > 0 && !$hideRename);
        $this->UpdateFormField('NamesToInst', 'value', false);
        $this->UpdateFormField('NamesInstPanel', 'caption', $inst > 0 ? $this->T('Linked to %s', IPS_GetName($inst)) : $this->T('Link Symcon instance – none'));
    }

    /** „Name der Instanz übernehmen“: Instanzname ins Namensfeld, Umbenennen der Instanz entfällt. Der Schalter „Shelly umbenennen“ bleibt, wie er ist. */
    private function NamesTake(int $inst): void
    {
        $c = $this->NamesCurrent($this->NamesQueue());
        if ($c === null || $inst < 10000 || !IPS_InstanceExists($inst)) {
            return;
        }
        $this->UpdateFormField('NamesName', 'value', trim(IPS_GetName($inst)));
        $this->NamesInstFields($inst, true);
    }

    /** Dialog „Name & Instanz“ mit dem aktuellen Gerät füllen – nach dem letzten: Formular neu laden, Zusammenfassung oben. */
    private function NamesShow(): void
    {
        $q = $this->NamesQueue();
        $c = $this->NamesCurrent($q);
        if ($c === null) {
            $n = ($q['n'] ?? []) + ['written' => 0, 'scheduled' => 0, 'renamed' => 0, 'saved' => 0, 'linked' => 0, 'skipped' => 0];
            $this->SetBuffer('NamesQueue', '');
            $this->SetBuffer('PendingResult', $this->T('Names: %d written into the Shellys, %d scheduled for wake-up, %d saved in the module, %d Symcon instance(s) renamed, %d link(s) changed.',
                $n['written'], $n['scheduled'], $n['saved'], $n['renamed'], $n['linked']));
            $this->ReloadForm();   // Dialog zu, Übersicht und „Geräte verwalten“ mit den neuen Namen
            return;
        }
        $e = $c['e'];
        $count = count($q['keys']);
        [, $can] = $this->NamesCan($c);
        $own = $c['row']['OwnName'];
        // Namensfeld: Name nur im Modul, sonst vorgemerkter Name, sonst Name im Shelly
        $name = $own !== '' ? $own : ($e['name_pending'] !== '' ? $e['name_pending'] : $c['dev']);
        // „Shelly umbenennen“ ist standardmäßig aus, damit niemand versehentlich Namen im Gerät überschreibt –
        // an nur, wenn schon ein Name fürs Aufwachen vorgemerkt ist (sonst würde Übernehmen die Vormerkung aufheben)
        $toShelly = $can && $own === '' && $e['name_pending'] !== '';
        $this->UpdateFormField('NamesHead', 'caption', $count > 1 ? $this->T('Device %d of %d', $q['pos'] + 1, $count) : '');
        $this->UpdateFormField('NamesDevice', 'caption', implode('  ·  ', array_filter([$e['id'] !== '' ? $e['id'] : $e['name'], $c['row']['Host'], $e['model']])));
        $this->UpdateFormField('NamesName', 'value', $name);
        $this->UpdateFormField('NamesToShelly', 'enabled', $can);
        $this->UpdateFormField('NamesToShelly', 'value', $toShelly);
        $this->NamesShellySwitch($c, $toShelly);
        $this->UpdateFormField('NamesInst', 'value', $c['inst']);
        $this->NamesInstFields($c['inst'], false);
        $this->UpdateFormField('NamesNextButton', 'caption', $q['pos'] + 1 < $count ? $this->T('Apply and next') : $this->T('Apply'));
        $this->UpdateFormField('NamesSkipButton', 'caption', $q['pos'] + 1 < $count ? $this->T('Skip') : $this->T('Cancel'));
    }

    /**
     * „Übernehmen“: ein Name, zwei Haken, wofür er gilt.
     * Haken „den Shelly“ an: Name ins Gerät schreiben (Batteriegerät schläft: vormerken) – ein Name nur im Modul entfällt.
     * Haken aus: Name gilt nur in diesem Modul. Leeres Feld: Name nur im Modul und Vormerkung verwerfen.
     * Haken „Instanz“: verknüpfte Symcon-Instanz genauso benennen. Die Verknüpfung selbst gilt sofort.
     */
    private function NamesNext(array $v): void
    {
        $q = $this->NamesQueue();
        $c = $this->NamesCurrent($q);
        if ($c === null) {
            $this->NamesShow();
            return;
        }
        $name = trim((string) ($v['name'] ?? ''));
        $inst = (int) ($v['inst'] ?? 0);
        $inst = $inst >= 10000 && IPS_InstanceExists($inst) ? $inst : 0;
        [$reachable, $can] = $this->NamesCan($c);
        $toShelly = (bool) ($v['shelly'] ?? false) && $can;
        $toInst = (bool) ($v['toinst'] ?? false) && $inst > 0;
        $label = $c['dev'] !== '' ? $c['dev'] : ($c['e']['name'] !== '' ? $c['e']['name'] : $c['row']['Host']);
        $done = [];
        $state = $this->ReadState();
        $orig = $state;
        $e = $state[$c['k']] ?? $this->EmptyEntry();
        $own = $c['row']['OwnName'];
        if ($name === '') {
            // Feld geleert: Name nur im Modul und Vormerkung verwerfen – es gilt wieder der Name aus dem Shelly
            $own = '';
            if ($e['name_pending'] !== '') {
                $e['name_pending'] = '';
                $done[] = $this->T('scheduled name cancelled');
            }
        } elseif ($toShelly && $c['asleep']) {
            $own = '';
            if ($name !== $c['dev']) {
                if ($e['name_pending'] !== $name) {
                    $e['name_pending'] = $name;
                    $q['n']['scheduled']++;
                    $done[] = $this->T('"%s" scheduled for wake-up', $name);
                }
            } elseif ($e['name_pending'] !== '') {
                $e['name_pending'] = '';
                $done[] = $this->T('scheduled name cancelled');
            }
        } elseif ($toShelly && $reachable) {
            if ($name === $c['dev']) {
                $own = '';
            } else {
                $res = $this->RpcBatch([$c['k'] => ['host' => $c['row']['Host'], 'timeout' => 10, 'password' => $this->PasswordFor($c['row']), 'auth' => $e['auth'],
                    'method' => 'Sys.SetConfig', 'params' => ['config' => ['device' => ['name' => $name]]]]])[$c['k']] ?? ['ok' => false, 'err' => 'offline', 'msg' => ''];
                if ($res['ok']) {
                    $e['devname'] = $name;
                    $own = '';
                    $q['n']['written']++;
                    $done[] = $this->T('"%s" written into the Shelly', $name);
                } else {
                    $done[] = $this->T('not written – %s', $this->ErrorText($res));
                }
            }
        } else {
            // Haken „den Shelly“ aus: Name gilt nur in diesem Modul (gleich dem Namen im Shelly = kein eigener Name nötig)
            $own = $name === $c['dev'] ? '' : $name;
            if ($e['name_pending'] !== '') {
                $e['name_pending'] = '';
                $done[] = $this->T('scheduled name cancelled');
            }
        }
        if ($own !== $c['row']['OwnName'] || $inst !== $c['inst']) {
            $this->StoreNameData($c['k'], $e['id'], $own, $inst);
            $this->SyncReferences();
            if ($own !== $c['row']['OwnName']) {
                $q['n']['saved']++;
                $done[] = $own !== '' ? $this->T('"%s" applies only in this module', $own) : $this->T('saved in the module');
            }
            if ($inst !== $c['inst']) {
                $q['n']['linked']++;
                $done[] = $inst > 0 ? $this->T('Symcon instance "%s" linked', IPS_GetName($inst)) : $this->T('link to the Symcon instance removed');
            }
        }
        if ($toInst && $name !== '' && IPS_GetName($inst) !== $name) {
            IPS_SetName($inst, $name);
            $q['n']['renamed']++;
            $done[] = $this->T('Symcon instance renamed to "%s"', $name);
        }
        $e['name'] = $this->ShownName(['OwnName' => $own, 'Instance' => $inst] + $c['row'], $e['devname']);
        $state[$c['k']] = $e;
        $this->SaveState($orig, $state);
        if (count($done) === 0) {
            $q['n']['skipped']++;
            $done[] = $this->T('nothing changed');
        }
        $text = $label . ': ' . implode(', ', $done);
        $this->LogMessage($text, KL_NOTIFY);
        $this->SendDebug('Namen', $text, 0);
        $q['pos']++;
        $this->SetBuffer('NamesQueue', json_encode($q));
        $this->UpdateFormField('NamesResult', 'caption', $text);
        $this->RefreshForm();
        $this->NamesShow();
    }

    /** „Überspringen“: nächstes Gerät. */
    private function NamesAdvance(string $why): void
    {
        $q = $this->NamesQueue();
        $c = $this->NamesCurrent($q);
        if ($c !== null) {
            $q['n']['skipped']++;
            $q['pos']++;
            $this->SetBuffer('NamesQueue', json_encode($q));
            $this->UpdateFormField('NamesResult', 'caption', ($c['e']['name'] !== '' ? $c['e']['name'] : $c['row']['Host']) . ': ' . $why);
        }
        $this->NamesShow();
    }

    /** Ergebnis, das nach dem Neuladen des Formulars oben stehen soll (z. B. nach „Name & Instanz“) – einmalig. */
    private function TakePendingResult(): string
    {
        $text = $this->GetBuffer('PendingResult');
        $this->SetBuffer('PendingResult', '');
        return $text !== '' ? date('H:i:s') . '  ' . $text : '';
    }

    /** Klick auf eine Zeile bzw. die Spalte „Instanz“ der Übersicht: Knopf unter der Liste auf die verknüpfte Symcon-Instanz dieses Geräts stellen. */
    private function PickInstance(string $host): void
    {
        $inst = 0;
        foreach ($this->DeviceRows() as $row) {
            if ($this->HostKey($row['Host']) === $this->HostKey($host)) {
                $inst = $row['Instance'] >= 10000 && IPS_InstanceExists($row['Instance']) ? $row['Instance'] : 0;
            }
        }
        $this->UpdateFormField('OpenInstance', 'objectID', $inst);
        $this->UpdateFormField('OpenInstance', 'enabled', $inst > 0);
        $this->UpdateFormField('OpenInstance', 'caption', $inst > 0 ? $this->T('Open "%s"', IPS_GetName($inst)) : $this->T('No Symcon instance linked'));
    }

    /** Installierte Version des Moduls, z. B. „Shelly Firmware-Check 1.0 (Build 25)“ – leer, falls Symcon sie nicht liefert. */
    private function BuildText(): string
    {
        if (!IPS_LibraryExists(self::LIBRARY_ID)) {
            return '';
        }
        $lib = IPS_GetLibrary(self::LIBRARY_ID);
        return $this->T('Shelly Firmware Check %s (build %d)', (string) ($lib['Version'] ?? ''), (int) ($lib['Build'] ?? 0));
    }

    // ------------------------------------------------------------ öffentlich

    /** Alle aktiven Geräte abfragen: installierte Version und verfügbares Update. */
    public function CheckAll(): bool
    {
        return $this->RunCheck(null, false);
    }

    /**
     * Abfrage aller aktiven Geräte ($only = null) oder nur der genannten (Host-Schlüssel, z. B. beim Wach-Signal).
     * $quiet: keine Meldungen im Formular (Abfrage im Hintergrund). false = gerade läuft schon eine Abfrage.
     */
    private function RunCheck(?array $only, bool $quiet, int $wait = 100): bool
    {
        $key = 'ShellyFWCheck' . $this->InstanceID . '_Check';
        if (!IPS_SemaphoreEnter($key, $wait)) {
            if (!$quiet) {
                $this->ShowResult($this->T('A check is already running …'));
            }
            return false;
        }
        try {
            $rows = $this->ActiveRows();
            if ($only !== null) {
                $rows = array_values(array_filter($rows, fn (array $r): bool => in_array($this->HostKey($r['Host']), $only, true)));
            }
            if (!$quiet) {
                $this->ShowResult($this->T('Checking … (%d devices, may take up to half a minute)', count($rows)));
            }
            $state = $this->ReadState();
            $orig = $state;   // Stand beim Start – beim Speichern mit inzwischen gestarteten Updates zusammenführen
            $now = time();
            $fast = [];       // Batteriegeräte: nur die schnelle Abfrage, solange sie wach sind

            // 1. Schritt: /shelly – geht ohne Anmeldung und liefert Name, Modell, Version
            $requests = [];
            foreach ($rows as $row) {
                $requests[$this->HostKey($row['Host'])] = ['url' => 'http://' . $row['Host'] . '/shelly', 'timeout' => 5];
            }
            $infos = $this->HttpBatch($requests);
            // Zweiter Versuch mit mehr Geduld für Netzgeräte ohne Antwort (schwaches WLAN, Gerät gerade beschäftigt).
            // Nicht für Batteriegeräte (schlafen) und nicht während eines Updates (Neustart ist dann normal).
            $slow = [];
            foreach ($rows as $row) {
                $k = $this->HostKey($row['Host']);
                if (!$row['Battery'] && ($infos[$k]['code'] ?? 0) === 0 && (int) ($state[$k]['upd_start'] ?? 0) === 0) {
                    $slow[$k] = ['url' => 'http://' . $row['Host'] . '/shelly', 'timeout' => self::SLOW_TIMEOUT, 'connect_ms' => self::SLOW_CONNECT_MS];
                }
            }
            if (count($slow) > 0) {
                $this->SendDebug('Abfrage', 'Zweiter Versuch (mehr Geduld): ' . implode(', ', array_keys($slow)), 0);
                foreach ($this->HttpBatch($slow) as $k => $res) {
                    if ($res['code'] !== 0) {
                        $infos[$k] = $res;
                    }
                }
            }

            $calls = [];
            $again = [];
            $justDone = [];   // Geräte, die in dieser Runde ein Update abgeschlossen haben
            $found = [];      // neu gefundene Updates (für die Benachrichtigung)
            $history = [];    // abgeschlossene Versionswechsel dieser Runde
            foreach ($rows as $row) {
                $k = $this->HostKey($row['Host']);
                $e = $state[$k] ?? $this->EmptyEntry();
                $info = $infos[$k] ?? ['code' => 0, 'body' => ''];
                $data = $info['code'] === 200 ? $this->DecodeJson($info['body']) : null;
                $e['checked'] = $now;
                $e['battery'] = $row['Battery'];
                if (!is_array($data)) {
                    $e['online'] = false;
                    $e['err'] = $row['Battery'] ? 'sleep' : 'offline';   // Batteriegeräte schlafen meist – kein Fehler
                    $state[$k] = $e;
                    continue;
                }
                $oldVer = $e['ver'];
                $e['online'] = true;
                $e['seen'] = $now;
                $e['err'] = '';
                $e['msg'] = '';
                if ((int) ($data['gen'] ?? 1) < 2) {
                    $e['devname'] = (string) ($data['type'] ?? 'Shelly Gen1');
                    $e['name'] = $this->ShownName($row, $e['devname']);
                    $e['ver'] = (string) ($data['fw'] ?? '');
                    $e['gen'] = 1;
                    $e['err'] = 'gen1';
                    $e['pending'] = false;   // Gen1 wird nicht unterstützt – Vormerkung verwerfen
                    $state[$k] = $e;
                    continue;
                }
                $e['id'] = (string) ($data['id'] ?? '');
                $name = trim((string) ($data['name'] ?? ''));
                $e['devname'] = $name !== '' ? $name : $e['id'];
                $e['name'] = $this->ShownName($row, $e['devname']);
                $e['model'] = (string) ($data['app'] ?? ($data['model'] ?? ''));
                $e['gen'] = (int) $data['gen'];
                $e['ver'] = (string) ($data['ver'] ?? '');
                $e['auth'] = (bool) ($data['auth_en'] ?? false);
                $e['slot'] = isset($data['slot']) ? (int) $data['slot'] : -1;

                if ($e['upd_start'] === 0 && $oldVer !== '' && $e['ver'] !== $oldVer) {
                    // Version hat sich geändert, ohne dass das Modul ein Update gestartet hat (Auto-Update, Weboberfläche, App)
                    $history[] = ['ts' => $now, 'name' => $e['name'], 'from' => $oldVer, 'to' => $e['ver'], 'by' => 'external'];
                    $this->LogMessage($this->T('%s: firmware was changed outside the module from %s to %s', $e['name'], $oldVer, $e['ver']), KL_NOTIFY);
                    $e['note'] = '';
                }
                if ($e['upd_start'] > 0) {
                    // Update wurde gestartet: nur auf die neue Version warten
                    if ($e['ver'] !== $e['upd_from']) {
                        $history[] = ['ts' => $now, 'name' => $e['name'], 'from' => $e['upd_from'], 'to' => $e['ver'],
                            'by' => $e['upd_chain'] > 0 ? 'chain' : ($e['upd_ext'] ? 'external' : 'module')];
                        $this->LogMessage($this->T('%s: firmware updated from %s to %s', $e['name'], $e['upd_from'], $e['ver']), KL_NOTIFY);
                        $e['upd_start'] = 0;
                        $e['avail'] = '';
                        $e['note'] = 'done|' . $e['upd_from'];
                        $e['note_ts'] = $now;
                        // Manche Geräte bieten das nächste Update erst einige Minuten nach dem Neustart an
                        // (Shelly 2.2.0/2.2.1) – so lange weiter nachsehen und dann das Folge-Update starten.
                        $e['chain_until'] = $this->ReadPropertyBoolean('ContinueUpdates') ? $now + self::CHAIN_WINDOW : 0;
                        $justDone[$k] = $row;
                    } elseif ($e['slot'] >= 0 && $e['upd_slot'] >= 0 && $e['slot'] !== $e['upd_slot'] && $e['upd_tries'] < self::MAX_STEPS) {
                        // Gerät hat neu gestartet (anderer Speicherplatz), meldet aber die alte Version:
                        // Zwischenschritt eines mehrstufigen Updates. Eine Runde abwarten, dann erneut anstoßen.
                        if ($e['upd_step'] === 0) {
                            $e['upd_step'] = $now;
                        } elseif ($now - $e['upd_step'] >= $this->StepWait()) {
                            $again[$k] = $row;
                        }
                    } elseif ($now - $e['upd_start'] > ($row['Battery'] ? self::BATTERY_VERIFY_MAX : self::VERIFY_MAX)) {
                        $this->LogMessage($this->T('%s: update not confirmed – version is still %s', $e['name'], $e['ver']), KL_WARNING);
                        $e['upd_start'] = 0;
                        $e['note'] = 'unconfirmed|' . $e['ver'];
                    }
                    if ($e['upd_start'] > 0) {
                        $state[$k] = $e;
                        continue;   // läuft noch: Gerät in Ruhe lassen
                    }
                    // fertig: gleich nachsehen, ob es ein weiteres Update gibt (Shelly aktualisiert teils in Stufen)
                }
                $state[$k] = $e;
                if ($row['Battery']) {
                    // Batteriegeräte sind nur rund 2 Sekunden wach – gleich nach dem Aufwachen beantwortet der H&T
                    // Shelly.CheckForUpdate in unter einer Sekunde (an Chris' Geräten beobachtet). Sys.GetStatus hilft nicht:
                    // die Update-Liste darin ist nach dem Tiefschlaf leer, und Shelly.Update ohne vorherige Abfrage lehnt
                    // das Gerät ab (-114 „No update info“).
                    $fast[$k] = ['host' => $row['Host'], 'method' => 'Shelly.CheckForUpdate', 'params' => [],
                        'timeout' => 8, 'password' => $this->PasswordFor($row), 'auth' => $e['auth']];
                    continue;
                }
                $calls[$k] = ['host' => $row['Host'], 'method' => 'Shelly.CheckForUpdate', 'params' => [],
                    'timeout' => 45, 'password' => $this->PasswordFor($row), 'auth' => $e['auth']];
                // Zeitpläne lesen: das automatische Update des Geräts ist ein Zeitplan, der Shelly.Update aufruft
                $calls[$k . '#sched'] = ['host' => $row['Host'], 'method' => 'Schedule.List', 'params' => [],
                    'timeout' => 15, 'password' => $this->PasswordFor($row), 'auth' => $e['auth']];
            }

            // Update läuft und Gerät startet gerade neu → nicht als Fehler zeigen
            foreach ($state as $k => $e) {
                if (($e['upd_start'] ?? 0) > 0 && !$e['online'] && $now - $e['upd_start'] > ($e['battery'] ? self::BATTERY_VERIFY_MAX : self::VERIFY_MAX)) {
                    $state[$k]['upd_start'] = 0;
                    $state[$k]['note'] = 'unreachable|';
                }
            }

            // Batteriegeräte zuerst – sie schlafen bald wieder ein
            $hosts = [];
            foreach ($rows as $row) {
                $hosts[$this->HostKey($row['Host'])] = $row;
            }
            $wakeStart = [];
            $wakeNames = [];
            foreach ($this->RpcBatch($fast) as $k => $res) {
                $e = $state[$k];
                if (!$res['ok']) {
                    if ($res['err'] === 'offline') {
                        $e['online'] = false;
                        $e['err'] = 'sleep';   // schon wieder eingeschlafen – kein Fehler; Vormerkung bleibt
                    } else {
                        $e['err'] = $res['err'];
                        $e['msg'] = $res['msg'];
                    }
                    $state[$k] = $e;
                    continue;
                }
                $e['sure'] = true;
                if ($e['name_pending'] !== '') {
                    // vorgemerkter Name (Namen abgleichen): jetzt schreiben, solange das Gerät wach ist
                    $wakeNames[$k] = ['host' => $hosts[$k]['Host'], 'method' => 'Sys.SetConfig', 'params' => ['config' => ['device' => ['name' => $e['name_pending']]]],
                        'timeout' => 10, 'password' => $this->PasswordFor($hosts[$k]), 'auth' => $e['auth']];
                }
                $e = $this->ApplyAvail($e, (string) ($res['result']['stable']['version'] ?? ''), $k, $found);
                if ($e['pending'] && $e['upd_start'] === 0) {
                    if ($e['avail'] !== '') {
                        $wakeStart[$k] = ['host' => $hosts[$k]['Host'], 'method' => 'Shelly.Update', 'params' => ['stage' => 'stable'],
                            'timeout' => 15, 'password' => $this->PasswordFor($hosts[$k]), 'auth' => $e['auth']];
                    } else {
                        $e['pending'] = false;   // nichts zu tun: Gerät ist aktuell
                        $this->LogMessage($this->T('%s: battery device is awake – no update available, scheduled update cleared', $e['name']), KL_NOTIFY);
                    }
                }
                $state[$k] = $e;
            }
            // vorgemerkte Namen zuerst (ein Update startet das Gerät neu)
            foreach ($this->RpcBatch($wakeNames) as $k => $res) {
                $e = $state[$k];
                if ($res['ok']) {
                    $this->LogMessage($this->T('%s: battery device is awake – name "%s" written', $e['name'], $e['name_pending']), KL_NOTIFY);
                    $e['devname'] = $e['name_pending'];
                    $e['name_pending'] = '';
                    $e['name_done'] = time();
                    $e['name'] = $this->ShownName($hosts[$k], $e['devname']);
                } else {
                    // bleibt vorgemerkt, nächster Versuch beim nächsten Aufwachen
                    $this->LogMessage($this->T('%s: scheduled name not written – %s', $e['name'], $this->ErrorText($res)), KL_WARNING);
                }
                $state[$k] = $e;
            }
            // vorgemerkte Updates sofort starten, solange das Gerät wach ist
            foreach ($this->RpcBatch($wakeStart) as $k => $res) {
                $e = $state[$k];
                if ($res['ok'] || $this->Busy($res)) {
                    $e = $this->MarkStarted($e, $now);
                    unset($found[$k]);
                    $this->LogMessage($this->T('%s: battery device is awake – scheduled update started', $e['name']), KL_NOTIFY);
                    $this->SetTimerInterval('Verify', self::VERIFY_SECONDS * 1000);
                } else {
                    if ($res['err'] === 'offline') {
                        $e['online'] = false;
                        $e['err'] = 'sleep';
                    }
                    // bleibt vorgemerkt und wird beim nächsten Aufwachen erneut versucht
                    $this->LogMessage($this->T('%s: scheduled update not started – %s', $e['name'], $this->ErrorText($res)), KL_WARNING);
                }
                $state[$k] = $e;
            }
            // schlafende Batteriegeräte: Update aus Geräten gleichen Modells ableiten
            foreach ($rows as $row) {
                $k = $this->HostKey($row['Host']);
                $e = $state[$k];
                if ($row['Battery'] && $e['err'] === 'sleep' && $e['avail'] === '' && $e['ver'] !== '' && $e['upd_start'] === 0) {
                    $sibling = $this->SiblingVersion($state, $e);
                    if ($sibling !== '') {
                        $state[$k] = $this->ApplyAvail($e, $sibling, $k, $found);
                    }
                }
            }

            // Mehrstufige Updates: nächsten Schritt anstoßen
            $steps = [];
            foreach ($again as $k => $row) {
                $steps[$k] = ['host' => $row['Host'], 'method' => 'Shelly.Update', 'params' => ['stage' => 'stable'],
                    'timeout' => 20, 'password' => $this->PasswordFor($row), 'auth' => $state[$k]['auth']];
            }
            foreach ($this->RpcBatch($steps) as $k => $res) {
                $e = $state[$k];
                if ($res['ok']) {
                    $e['upd_tries']++;
                    $e['upd_start'] = $now;
                    $e['upd_slot'] = $e['slot'];
                    $e['upd_step'] = 0;
                    $this->LogMessage($this->T('%s: intermediate step done (still %s) – update to %s triggered again (step %d)',
                        $e['name'], $e['ver'], $e['upd_target'], $e['upd_tries']), KL_NOTIFY);
                } elseif ($this->Busy($res) || $this->Settling($res)) {
                    // Das Gerät macht von selbst weiter bzw. bestätigt gerade die neue Firmware (z. B. Shelly 2.2.0 in zwei Schritten auf dem Plug S Gen3,
                    // Forum demel42) – kein Fehler: weiter auf die neue Version warten.
                    $e['upd_slot'] = $e['slot'];
                    $e['upd_step'] = 0;
                    $this->SendDebug('Update', $e['name'] . ': nächster Schritt läuft im Gerät schon von selbst – warte weiter', 0);
                } else {
                    $e['upd_start'] = 0;
                    $e['note'] = 'stepfail|' . $res['msg'];
                    $this->LogMessage($e['name'] . ': ' . $this->NoteText($e['note']), KL_WARNING);
                }
                $state[$k] = $e;
            }

            // 2. Schritt: nach Updates fragen (das Gerät fragt dafür selbst beim Shelly-Server nach)
            foreach ($this->RpcBatch($calls) as $k => $res) {
                if (substr((string) $k, -6) === '#sched') {
                    $k = substr((string) $k, 0, -6);
                    $state[$k] = array_merge($state[$k], $this->ReadAutoUpdate($res));
                    continue;
                }
                $e = $state[$k];
                if (!$res['ok']) {
                    $e['err'] = $res['err'];
                    $e['msg'] = $res['msg'];
                } else {
                    $e['sure'] = true;
                    $e = $this->ApplyAvail($e, (string) ($res['result']['stable']['version'] ?? ''), $k, $found);
                }
                $state[$k] = $e;
            }

            // Folge-Updates: Gerät hat gerade ein Update abgeschlossen und bietet schon das nächste an
            // (z. B. 2.0.0 → 2.0.3 → 2.2.0). Auf Wunsch gleich weiter bis zur neuesten Version.
            if ($this->ReadPropertyBoolean('ContinueUpdates')) {
                $next = [];
                foreach ($rows as $row) {
                    $k = $this->HostKey($row['Host']);
                    $e = $state[$k] ?? null;
                    if ($e === null || (!isset($justDone[$k]) && $e['chain_until'] < $now) || $e['upd_start'] > 0) {
                        continue;
                    }
                    if ($e['err'] === '' && $e['avail'] !== '' && $e['upd_chain'] < self::MAX_CHAIN) {
                        $next[$k] = ['host' => $row['Host'], 'method' => 'Shelly.Update', 'params' => ['stage' => 'stable'],
                            'timeout' => 20, 'password' => $this->PasswordFor($row), 'auth' => $e['auth']];
                    }
                }
                foreach ($this->RpcBatch($next) as $k => $res) {
                    $e = $state[$k];
                    if ($res['ok'] || $this->Busy($res)) {   // „Already in progress“: das Gerät aktualisiert schon – mitzählen und überwachen
                        $chain = $e['upd_chain'] + 1;
                        $e = $this->MarkStarted($e, $now);
                        $e['upd_chain'] = $chain;
                        unset($found[$k]);   // läuft von selbst weiter – keine Benachrichtigung nötig
                        $this->LogMessage($this->T('%s: follow-up update from %s to %s started', $e['name'], $e['ver'], $e['avail']), KL_NOTIFY);
                    } elseif ($this->Settling($res)) {
                        // „Not committed“: Das Gerät bestätigt die eben installierte Firmware noch – im Folge-Update-Fenster
                        // nächste Runde einfach erneut versuchen (Mini Gen4, Forum power1625). Keine Warnung.
                        $this->SendDebug('Update', $e['name'] . ': Folge-Update wartet, bis das Gerät die neue Firmware bestätigt hat', 0);
                    } else {
                        $this->LogMessage($this->T('%s: follow-up update to %s not started – %s', $e['name'], $e['avail'], $this->ErrorText($res)), KL_WARNING);
                    }
                    $state[$k] = $e;
                }
                if (count($next) > 0) {
                    $this->SetTimerInterval('Verify', self::VERIFY_SECONDS * 1000);
                }
            }

            $this->SaveState($orig, $state);
            if ($only === null) {
                $this->WriteAttributeInteger('LastCheck', $now);
            }
            $this->AddHistory($history);
            $this->PublishValues();
            $this->RefreshForm();
            if (count($found) > 0) {
                $this->Notify($this->T('Shelly firmware'), count($found) === 1 ? $this->T('Update available: %s', implode(', ', $found)) : $this->T('%d updates available: %s', count($found), implode(', ', $found)));
            }
            if ($quiet) {
                return true;
            }
            $c = $this->Counts();
            $this->ShowResult($this->T('Check finished: %d devices checked', $c['total']) . ', '
                . ($c['updates'] > 0 ? $this->T('%d with update', $c['updates']) : $this->T('no update available'))
                . ($c['running'] > 0 ? ', ' . $this->T('%d update(s) running', $c['running']) : '')
                . ($c['offline'] > 0 ? ', ' . $this->T('%d not reachable', $c['offline']) : '') . '.');
            return true;
        } finally {
            IPS_SemaphoreLeave($key);
        }
    }

    /** Gemeldete Version eintragen; neu gefundene Updates landen in $found (Benachrichtigung). */
    private function ApplyAvail(array $e, string $avail, string $k, array &$found): array
    {
        if ($avail === $e['ver']) {
            $avail = '';
        }
        if ($avail !== '' && $e['avail'] !== $avail) {
            $this->LogMessage($this->T('%s: firmware %s available (installed %s)', $e['name'], $avail, $e['ver']), KL_NOTIFY);
            if (!$this->NoteIsDone($e['note'])) {
                $e['note'] = '';
            }
            $found[$k] = $e['name'] . ' (' . $avail . ')';
        }
        $e['avail'] = $avail;
        return $e;
    }

    /**
     * Neueste stabile Version, die ein anderes Gerät gleichen Modells installiert hat oder angeboten bekommt –
     * nur wenn sie neuer ist als die des Geräts. Batteriegeräte melden ihr Update nach dem Aufwachen meist nicht.
     */
    private function SiblingVersion(array $state, array $e): string
    {
        $best = '';
        foreach ($state as $other) {
            if (!is_array($other) || ($other['model'] ?? '') !== $e['model'] || $e['model'] === '' || ($other['id'] ?? '') === $e['id']) {
                continue;
            }
            foreach ([(string) ($other['ver'] ?? ''), (string) ($other['avail'] ?? '')] as $v) {
                if ($v !== '' && strpos($v, '-') === false && ($best === '' || version_compare($v, $best, '>'))) {
                    $best = $v;
                }
            }
        }
        return ($best !== '' && $e['ver'] !== '' && version_compare($best, $e['ver'], '>')) ? $best : '';
    }

    /** Merker setzen: Update auf die verfügbare Version wurde gerade angestoßen. */
    private function MarkStarted(array $e, int $now): array
    {
        $e['upd_start'] = $now;
        $e['upd_from'] = $e['ver'];
        $e['upd_target'] = $e['avail'];
        $e['upd_slot'] = $e['slot'];
        $e['upd_tries'] = 1;
        $e['upd_step'] = 0;
        $e['upd_chain'] = 0;
        $e['upd_ext'] = false;
        $e['pending'] = false;
        $e['note'] = '';
        return $e;
    }

    /** Update für ein Gerät starten (Host = IP-Adresse wie in der Liste). */
    public function UpdateDevice(string $Host): bool
    {
        $Host = $this->CleanHost($Host);
        if ($Host === '') {
            $this->ShowResult($this->T('No device given.'));
            return false;
        }
        $ok = $this->StartUpdate($Host, $message);
        $this->ShowResult($message);
        $this->RefreshForm();
        return $ok;
    }

    /** Alle verfügbaren Updates nacheinander starten. Rückgabe: Anzahl der Geräte. */
    public function UpdateAll(): int
    {
        return $this->QueueUpdates(null);
    }

    /** Updates für ausgewählte Geräte starten. Hosts = JSON-Liste der IP-Adressen, z. B. '["192.168.1.50","192.168.1.51"]'. */
    public function UpdateSelected(string $Hosts): int
    {
        $list = json_decode($Hosts, true);
        if (!is_array($list) || count($list) === 0) {
            $this->ShowResult($this->T('Nothing selected – tick the "Select" column in the overview.'));
            return 0;
        }
        return $this->QueueUpdates(array_map([$this, 'HostKey'], array_map('strval', $list)));
    }

    /** @param string[]|null $only Host-Schlüssel, null = alle */
    private function QueueUpdates(?array $only): int
    {
        $state = $this->ReadState();
        $queue = [];
        $marked = [];
        foreach ($this->ActiveRows() as $row) {
            $k = $this->HostKey($row['Host']);
            if ($only !== null && !in_array($k, $only, true)) {
                continue;
            }
            if (!$this->CanUpdate($state[$k] ?? null, $only !== null)) {
                continue;
            }
            if ($state[$k]['err'] === 'sleep') {
                $marked[] = $row['Host'];   // schläft: nur vormerken, kein Abstand nötig
            } else {
                $queue[] = $row['Host'];
            }
        }
        foreach ($marked as $host) {
            $this->StartUpdate($host, $message);
        }
        if (count($marked) > 0) {
            // vorgemerkte Geräte aus der Auswahl nehmen – ihr Haken zeigt ab jetzt die Vormerkung
            $selected = json_decode($this->GetBuffer('Selected'), true);
            $keys = array_map([$this, 'HostKey'], $marked);
            $this->SetBuffer('Selected', json_encode(array_values(array_diff(is_array($selected) ? $selected : [], $keys))));
        }
        if (count($queue) === 0 && count($marked) > 0) {
            $this->ShowResult(count($marked) === 1 ? (string) $message
                : $this->T('%d battery devices are sleeping – their updates are scheduled and start when they next wake up.', count($marked)));
            $this->RefreshForm();
            return count($marked);
        }
        if (count($queue) === 0) {
            $this->ShowResult($only === null
                ? $this->T('No device with an available update – press "Check now" first if needed.')
                : $this->T('No update is available for the selected devices (or it is already running).'));
            return 0;
        }
        $count = count($queue) + count($marked);
        $gap = max(5, $this->ReadPropertyInteger('UpdateGap'));
        $this->SetBuffer('Selected', '[]');
        // Läuft schon eine Warteschlange, hinten anhängen (Abstand bleibt) – nicht ersetzen
        $waiting = json_decode($this->GetBuffer('Queue'), true);
        $waiting = is_array($waiting) ? $waiting : [];
        $this->SetBuffer('Queue', json_encode(array_values(array_unique(array_merge($waiting, $queue)))));
        if (count($waiting) === 0) {
            $this->WorkQueue();
        }
        $this->ShowResult($count === 1
            ? $this->T('1 update started. The status in the overview shows the progress.')
            : $this->T('%d updates scheduled – one device every %d seconds. The status in the overview shows the progress.', $count, $gap));
        return $count;
    }

    /** $picked: ausdrücklich ausgewählt – ein schlafendes Batteriegerät wird dann auch ohne bekanntes Update vorgemerkt. */
    private function CanUpdate(?array $e, bool $picked = false): bool
    {
        if ($e === null || $e['upd_start'] > 0 || $e['pending']) {
            return false;
        }
        if ($e['battery'] && $e['err'] === 'sleep') {
            // ausdrücklich ausgewählt: auch wenn noch kein Update bekannt ist oder das Gerät noch nie wach war
            return $e['avail'] !== '' || $picked;
        }
        return $e['avail'] !== '' && $e['online'] && $e['err'] === '';
    }

    /** Shellys per mDNS suchen und in die Liste eintragen (wirksam erst nach „Änderungen übernehmen“). */
    public function Discover(): int
    {
        $ranges = $this->ScanRanges($rangeErrors);
        // Eigenes Netz von Symcon immer mit durchsuchen – die Netzwerksuche (mDNS) findet nicht jeden Shelly.
        // Netze, die schon in einem eingetragenen Bereich stecken, nicht doppelt.
        $own = [];
        foreach ($this->OwnNetworks() as [$first, $last]) {
            $covered = false;
            foreach ($ranges as [$a, $b]) {
                $covered = $covered || ($first >= $a && $last <= $b);
            }
            if (!$covered) {
                $own[] = [$first, $last];
            }
        }
        $ownText = implode(', ', array_map(fn (array $r): string => long2ip($r[0] - 1) . '/24', $own));
        $all = array_merge($own, $ranges);
        $addresses = 0;
        foreach ($all as $r) {
            $addresses += $r[1] - $r[0] + 1;
        }
        if (count($own) > 0) {
            $this->ShowResult($this->T('Searching … (own network %s%s – %d addresses, takes a few seconds)', $ownText,
                count($ranges) > 0 ? ' ' . $this->T('and %d further ranges', count($ranges)) : '', $addresses), 'SearchResult');
        } else {
            $this->ShowResult(count($ranges) > 0 ? $this->T('Searching … (own network and %d further ranges with %d addresses)', count($ranges), $addresses) : $this->T('Searching … (own network)'), 'SearchResult');
        }
        $mdns = $this->QueryMdns();
        if ($mdns === null && count($all) === 0) {
            $this->ShowResult($this->T('Searching the own network needs the Symcon instance "DNS-SD Control" – it was not found. Please add devices by hand or enter an address range under "Manage devices".')
                . ($rangeErrors !== '' ? ' ' . $rangeErrors : ''), 'SearchResult');
            return 0;
        }
        // Jede Adresse direkt fragen: Die Netzwerksuche (mDNS) liefert auch veraltete Einträge, mehrere Namen
        // oder Adressen für ein Gerät (z. B. LAN und WLAN). Gezählt wird jedes Gerät einmal – nach seiner ID.
        $mdnsIps = array_map('strval', array_keys($mdns ?? []));
        $ips = $mdnsIps;
        foreach ($all as [$first, $last]) {
            for ($n = $first; $n <= $last; $n++) {
                $ips[] = long2ip($n);
            }
        }
        $devices = $this->ProbeAddresses(array_values(array_unique($ips)), $gen1, $silent);
        // Von der Netzwerksuche gemeldet, aber keine Antwort: noch einmal mit mehr Geduld (schwaches WLAN)
        $retry = array_values(array_intersect($mdnsIps, $silent));
        if (count($retry) > 0) {
            foreach ($this->ProbeAddresses($retry, $gen1b, $silent, self::SLOW_TIMEOUT, self::SLOW_CONNECT_MS) as $id => $dev) {
                $devices[$id] = ['name' => $devices[$id]['name'] ?? $dev['name'], 'ips' => array_values(array_unique(array_merge($devices[$id]['ips'] ?? [], $dev['ips'])))];
            }
            $gen1 += $gen1b;
        }
        $rows = $this->DeviceRows();
        $state = $this->ReadState();
        $byHost = [];
        $byId = [];
        foreach ($rows as $i => $row) {
            $k = $this->HostKey($row['Host']);
            $byHost[$k] = $i;
            $id = strtolower((string) ($state[$k]['id'] ?? ''));
            if ($id !== '') {
                $byId[$id] = $i;
            }
        }
        $list = $this->ConfigRows($rows);
        $new = 0;
        $moved = 0;
        foreach ($devices as $id => $dev) {
            $known = false;
            foreach ($dev['ips'] as $ip) {
                $known = $known || isset($byHost[$this->HostKey($ip)]);
            }
            if ($known) {
                continue;   // steht schon in der Liste (unter einer seiner Adressen)
            }
            $ip = $dev['ips'][0];
            if (isset($byId[$id])) {
                // bekanntes Gerät mit neuer IP-Adresse
                $list[$byId[$id]]['Host'] = $ip;
                $list[$byId[$id]]['rowColor'] = '#C0C0FF';
                $moved++;
                continue;
            }
            $byHost[$this->HostKey($ip)] = count($list);
            $list[] = ['Active' => true, 'Name' => $dev['name'], 'Host' => $ip, 'OwnPassword' => false, 'Password' => '', 'Battery' => false, 'WakeVar' => 0, 'rowColor' => '#C0C0FF'];
            $new++;
        }
        if ($new + $moved > 0) {
            $this->UpdateFormField('Devices', 'values', json_encode($list));
            $this->UpdateFormField('PanelDevices', 'expanded', true);
            $text = $this->T('%d Shelly(s) found on the network: %d new', count($devices), $new) . ($moved > 0 ? ', ' . $this->T('%d with a new IP address', $moved) : '')
                . ' – ' . $this->T('marked blue in the list below. Now press "Apply changes".');
        } else {
            $text = $this->T('%d Shelly(s) found on the network – all of them are already in the list.', count($devices));
        }
        if ($gen1 > 0) {
            $text .= ' ' . $this->T('%d Gen1 device(s) skipped.', $gen1);
        }
        if (count($own) > 0) {
            $text .= ' ' . $this->T('Own network %s searched address by address.', $ownText);
        } elseif (count($ranges) === 0) {
            // eigenes Netz nicht ermittelbar: Netzwerksuche findet nicht immer alle
            $text .= ' ' . $this->T('A device is missing? Enter your own network as an address range under "Manage devices" – then every address is asked directly.');
        }
        $this->ShowResult($text . ($rangeErrors !== '' ? ' ' . $rangeErrors : ''), 'SearchResult');
        return $new;
    }

    // ------------------------------------------------ Suche in Adressbereichen

    /**
     * Adressbereiche aus der Einstellung als [erste, letzte] (Zahlen). Erlaubt: „Von“ + „Bis“,
     * nur „Von“ (dann das ganze Netz dieser Adresse, .1 bis .254) oder Kurzform 192.168.20.0/24 in „Von“.
     * @return array<int,array{0:int,1:int}>
     */
    private function ScanRanges(?string &$errors): array
    {
        $errors = '';
        $out = [];
        $raw = json_decode($this->ReadPropertyString('ScanRanges'), true);
        foreach (is_array($raw) ? $raw : [] as $r) {
            $from = trim((string) ($r['From'] ?? ''));
            $to = trim((string) ($r['To'] ?? ''));
            if ($from === '') {
                continue;
            }
            $first = false;
            $last = false;
            if (preg_match('#^(\\d+\\.\\d+\\.\\d+\\.\\d+)/(\\d+)$#', $from, $m) && (int) $m[2] >= 16 && (int) $m[2] <= 30) {
                $base = ip2long($m[1]);
                if ($base !== false) {
                    $size = 1 << (32 - (int) $m[2]);
                    $net = $base & ~($size - 1);
                    $first = $net + 1;
                    $last = $net + $size - 2;
                }
            } else {
                $first = ip2long($from);
                if ($first !== false && $to === '') {
                    $net = $first & ~255;      // nur „Von“: das ganze Netz dieser Adresse
                    $first = $net + 1;
                    $last = $net + 254;
                } elseif (preg_match('/^\\d+$/', $to) && $first !== false) {
                    $last = ($first & ~255) + (int) $to;   // „Bis“ nur als letzte Zahl, z. B. 254
                } else {
                    $last = ip2long($to);
                }
            }
            if ($first === false || $last === false || $last < $first) {
                $errors .= $this->T('Range "%s" is not a valid entry and was skipped.', $from . ($to !== '' ? ' – ' . $to : '')) . ' ';
                continue;
            }
            if ($last - $first + 1 > self::SCAN_MAX) {
                $errors .= $this->T('Range "%s" is larger than %d addresses and was skipped.', $from . ($to !== '' ? ' – ' . $to : ''), self::SCAN_MAX) . ' ';
                continue;
            }
            $out[] = [$first, $last];
        }
        return $out;
    }

    /**
     * Eigene Netze von Symcon (je .1–.254 um die eigene Adresse), nur private Adressen (10.x, 172.16–31.x, 192.168.x),
     * ohne virtuelle Adapter (Docker, VPN, VM). Höchstens OWN_NETS_MAX Netze.
     * @return array<int,array{0:int,1:int}>
     */
    private function OwnNetworks(): array
    {
        $out = [];
        foreach ($this->OwnAddresses() as $ip) {
            $n = ip2long($ip);
            if ($n === false) {
                continue;
            }
            $private = ($n & 0xFF000000) === 0x0A000000 || ($n & 0xFFF00000) === 0xAC100000 || ($n & 0xFFFF0000) === 0xC0A80000;
            if (!$private) {
                continue;
            }
            $net = $n & ~255;
            $out[$net] = [$net + 1, $net + 254];
        }
        $out = array_slice(array_values($out), 0, self::OWN_NETS_MAX);
        $this->SendDebug('Suche', 'Eigene Netze: ' . (count($out) > 0 ? implode(', ', array_map(fn (array $r): string => long2ip($r[0] - 1) . '/24', $out)) : 'keine ermittelt'), 0);
        return $out;
    }

    /** IPv4-Adressen von Symcon (über Sys_GetNetworkInfo; ohne virtuelle Adapter). */
    protected function OwnAddresses(): array
    {
        $ips = [];
        if (function_exists('Sys_GetNetworkInfo')) {
            $info = @Sys_GetNetworkInfo();
            foreach (is_array($info) ? $info : [] as $adapter) {
                $desc = (string) ($adapter['Description'] ?? '');
                if (preg_match('/docker|veth|virbr|vmnet|virtualbox|tailscale|zerotier|wireguard|wintun|loopback|\\b(lo|tun\\d*|tap\\d*|wg\\d*)\\b/i', $desc)) {
                    continue;
                }
                $ip = trim((string) ($adapter['IP'] ?? ''));
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                    $ips[] = $ip;
                }
            }
            return $ips;
        }
        // ohne Sys_GetNetworkInfo: Adresse, über die Symcon ins Netz geht (UDP „verbinden“ sendet nichts)
        $fp = @stream_socket_client('udp://8.8.8.8:53', $errno, $errstr, 1);
        if ($fp !== false) {
            $name = (string) stream_socket_get_name($fp, false);
            fclose($fp);
            $ip = substr($name, 0, (int) strrpos($name, ':'));
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $ips[] = $ip;
            }
        }
        return $ips;
    }

    /**
     * Adressen direkt nach /shelly fragen (je 128 gleichzeitig). Ergebnis: Shellys ab Gen2 nach Geräte-ID,
     * mit allen Adressen, unter denen sie geantwortet haben. $gen1 = Anzahl gefundener Gen1-Geräte,
     * $silentIps = Adressen ohne Antwort.
     * @return array<string,array{name:string,ips:array<int,string>}>
     */
    private function ProbeAddresses(array $ips, ?int &$gen1, ?array &$silentIps = null, int $timeout = 3, int $connectMs = 1500): array
    {
        $gen1 = 0;
        $found = [];
        $silent = 0;
        $silentIps = [];
        foreach (array_chunk($ips, 128) as $chunk) {
            $requests = [];
            foreach ($chunk as $ip) {
                $requests[$ip] = ['url' => 'http://' . $ip . '/shelly', 'timeout' => $timeout, 'connect_ms' => $connectMs, 'quiet' => true];
            }
            foreach ($this->HttpBatch($requests) as $ip => $res) {
                $data = $res['code'] === 200 ? $this->DecodeJson($res['body']) : null;
                if (!is_array($data)) {
                    $silent++;
                    if ($res['code'] === 0) {
                        $silentIps[] = (string) $ip;
                    }
                    continue;
                }
                $id = strtolower((string) ($data['id'] ?? ''));
                if (!isset($data['gen']) || (int) $data['gen'] < 2) {
                    $gen1 += isset($data['type']) || isset($data['mac']) ? 1 : 0;
                    continue;
                }
                if ($id === '') {
                    continue;
                }
                $found[$id] = $found[$id] ?? ['name' => (string) (($data['name'] ?? '') ?: $data['id']), 'ips' => []];
                $found[$id]['ips'][] = (string) $ip;
            }
        }
        $this->SendDebug('Suche', count($ips) . ' Adressen gefragt, ' . count($found) . ' Shellys (Gen2+), ' . $gen1 . ' Gen1, '
            . $silent . ' ohne Antwort: ' . json_encode($found), 0);
        return $found;
    }

    // ----------------------------------------------------------------- Verlauf

    private function AddHistory(array $entries): void
    {
        if (count($entries) === 0) {
            return;
        }
        $history = json_decode($this->ReadAttributeString('History'), true);
        $history = array_merge($entries, is_array($history) ? $history : []);   // neueste zuerst
        $this->WriteAttributeString('History', json_encode(array_slice($history, 0, self::HISTORY_MAX)));
        $this->UpdateFormField('History', 'values', json_encode($this->HistoryRows()));
        $this->UpdateFormField('PanelHistory', 'caption', $this->HistoryTitle());
    }

    private function HistoryRows(): array
    {
        $history = json_decode($this->ReadAttributeString('History'), true);
        $by = ['module' => $this->T('Module'), 'chain' => $this->T('Module (follow-up update)'), 'external' => $this->T('not via the module')];
        $rows = [];
        foreach (is_array($history) ? $history : [] as $h) {
            $rows[] = ['Time' => date('d.m.Y H:i', (int) ($h['ts'] ?? 0)), 'Name' => (string) ($h['name'] ?? ''),
                'From' => (string) ($h['from'] ?? ''), 'To' => (string) ($h['to'] ?? ''), 'By' => $by[(string) ($h['by'] ?? '')] ?? (string) ($h['by'] ?? '')];
        }
        return $rows;
    }

    /** Update-Verlauf als JSON (neueste zuerst): ts, name, from, to, by (module = dieses Modul, chain = Folge-Update, external = nicht über das Modul: Auto-Update des Geräts, Weboberfläche, App, Shelly selbst). */
    public function GetHistory(): string
    {
        $history = json_decode($this->ReadAttributeString('History'), true);
        return json_encode(is_array($history) ? $history : []);
    }

    /** Stand aller Geräte als JSON (für eigene Skripte, z. B. Benachrichtigungen). */
    public function GetDevices(): string
    {
        $state = $this->ReadState();
        $out = [];
        foreach ($this->DeviceRows() as $row) {
            $e = $state[$this->HostKey($row['Host'])] ?? $this->EmptyEntry();
            $out[] = [
                'host'      => $row['Host'],
                'active'    => $row['Active'],
                'name'      => $e['name'],
                'deviceName' => $e['devname'],
                'instance'  => $row['Instance'] >= 10000 && IPS_InstanceExists($row['Instance']) ? $row['Instance'] : 0,
                'id'        => $e['id'],
                'model'     => $e['model'],
                'gen'       => $e['gen'],
                'online'    => $e['online'],
                'installed' => $e['ver'],
                'available' => $e['avail'],
                'updating'  => $e['upd_start'] > 0,
                'battery'   => $row['Battery'],
                'pending'   => $e['pending'],
                'namePending' => $e['name_pending'],
                'autoUpdate' => $e['auto'] === '' ? 'unknown' : $e['auto'],
                'autoUpdateSchedule' => $e['auto_spec'],
                'password'  => $this->AuthKnown($e) ? $e['auth'] : null,   // Weboberfläche mit Passwort geschützt (null = noch unbekannt)
                'status'    => $this->StateText($e)
            ];
        }
        return json_encode($out);
    }

    // ------------------------------------------------------- Auto-Update lesen

    /** Aus der Antwort von Schedule.List: gibt es einen Zeitplan, der Shelly.Update aufruft? */
    private function ReadAutoUpdate(array $res): array
    {
        // Die Weboberfläche lässt beim Umschalten abgeschaltete Einträge liegen (an Plug M #2: 6 abgeschaltete + 1 eingeschalteter).
        // Maßgeblich ist deshalb der EINGESCHALTETE Eintrag, nicht der erste.
        if (!$res['ok'] || !is_array($res['result'])) {
            return ['auto' => '', 'auto_spec' => '', 'auto_jobs' => []];
        }
        $ids = [];
        $active = '';
        $spec = '';
        foreach ((array) ($res['result']['jobs'] ?? []) as $job) {
            $calls = (array) ($job['calls'] ?? []);
            if (count($calls) !== 1 || strtolower((string) ($calls[0]['method'] ?? '')) !== 'shelly.update') {
                continue;   // fremder Zeitplan (z. B. Schaltzeiten) – nie anfassen
            }
            $ids[] = (int) ($job['id'] ?? -1);
            if (!empty($job['enable'])) {
                $stage = strtolower((string) ($calls[0]['params']['stage'] ?? 'stable')) === 'beta' ? 'beta' : 'stable';
                if ($active === '' || $stage === 'beta') {
                    $active = $stage;
                    $spec = (string) ($job['timespec'] ?? '');
                }
            }
        }
        return ['auto' => $active !== '' ? $active : 'off', 'auto_spec' => $spec, 'auto_jobs' => $ids];
    }

    private function AutoText(array $e): string
    {
        $labels = ['off' => $this->T('Off'), 'stable' => 'Stable', 'beta' => 'Beta'];
        return $labels[$e['auto']] ?? '';
    }

    /**
     * Automatisches Firmware-Update in den Geräten umstellen.
     * Hosts = JSON-Liste der IP-Adressen, Mode = 'off', 'stable' oder 'beta'. Rückgabe: Anzahl umgestellter Geräte.
     */
    public function SetAutoUpdate(string $Hosts, string $Mode): int
    {
        $Mode = strtolower($Mode);
        $list = json_decode($Hosts, true);
        if (!in_array($Mode, ['off', 'stable', 'beta'], true)) {
            $this->ShowResult($this->T('Auto update: unknown setting "%s".', $Mode));
            return 0;
        }
        if (!is_array($list) || count($list) === 0) {
            $this->ShowResult($this->T('Nothing selected – tick the "Select" column in the overview.'));
            return 0;
        }
        $key = 'ShellyFWCheck' . $this->InstanceID . '_Check';
        if (!IPS_SemaphoreEnter($key, 60000)) {
            $this->ShowResult($this->T('A check is running right now – please try again in a moment.'));
            return 0;
        }
        try {
            $this->ShowResult($this->T('Changing auto update …'));
            $only = array_map([$this, 'HostKey'], array_map('strval', $list));
            $state = $this->ReadState();
            $orig = $state;
            $base = [];
            foreach ($this->ActiveRows() as $row) {
                $k = $this->HostKey($row['Host']);
                if (in_array($k, $only, true) && isset($state[$k]) && $state[$k]['gen'] >= 2) {
                    $base[$k] = ['host' => $row['Host'], 'timeout' => 15, 'password' => $this->PasswordFor($row), 'auth' => $state[$k]['auth']];
                }
            }
            if (count($base) === 0) {
                $this->ShowResult($this->T('None of the selected devices is known – press "Check now" first if needed.'));
                return 0;
            }
            $failed = [];
            // 1. aktuellen Stand frisch lesen
            $todo = [];
            foreach ($this->RpcBatch($this->AutoCalls($base, 'Schedule.List', [])) as $k => $res) {
                if (!$res['ok']) {
                    $failed[$k] = $this->ErrorText($res);
                    continue;
                }
                $todo[$k] = $this->ReadAutoUpdate($res)['auto_jobs'];
            }
            // 2. alle bisherigen Update-Zeitpläne entfernen (auch abgeschaltete Reste) – je Gerät einer pro Runde
            while (true) {
                $calls = [];
                foreach ($todo as $k => $ids) {
                    if (count($ids) > 0 && !isset($failed[$k])) {
                        $calls[$k] = $base[$k] + ['method' => 'Schedule.Delete', 'params' => ['id' => array_shift($todo[$k])]];
                    }
                }
                if (count($calls) === 0) {
                    break;
                }
                foreach ($this->RpcBatch($calls) as $k => $res) {
                    if (!$res['ok']) {
                        $failed[$k] = $this->ErrorText($res);
                    }
                }
            }
            // 3. neuen Zeitplan anlegen – gleicher Aufbau wie von der Weboberfläche (täglich 0 Uhr)
            if ($Mode !== 'off') {
                $job = ['enable' => true, 'timespec' => '0 0 0 * * 0,1,2,3,4,5,6',
                    'calls' => [['method' => 'Shelly.Update', 'params' => ['stage' => $Mode], 'origin' => 'shelly_service']]];
                $retry = [];
                foreach ($this->RpcBatch($this->AutoCalls(array_diff_key(array_intersect_key($base, $todo), $failed), 'Schedule.Create', $job)) as $k => $res) {
                    if (!$res['ok']) {
                        $retry[$k] = $base[$k];
                    }
                }
                // Ersatz für Geräte, die das Feld „origin“ nicht annehmen
                unset($job['calls'][0]['origin']);
                foreach ($this->RpcBatch($this->AutoCalls($retry, 'Schedule.Create', $job)) as $k => $res) {
                    if (!$res['ok']) {
                        $failed[$k] = $this->ErrorText($res);
                    }
                }
            }
            // 4. Ergebnis zurücklesen
            $done = 0;
            foreach ($this->RpcBatch($this->AutoCalls($base, 'Schedule.List', [])) as $k => $res) {
                $state[$k] = array_merge($state[$k], $this->ReadAutoUpdate($res));
                if (!isset($failed[$k]) && $state[$k]['auto'] === $Mode) {
                    $done++;
                    $this->LogMessage($this->T('%s: auto update in the device set to "%s"', $state[$k]['name'], $this->AutoText($state[$k])), KL_NOTIFY);
                } elseif (!isset($failed[$k])) {
                    $failed[$k] = $this->T('Device then reports "%s"', $this->AutoText($state[$k]));
                }
            }
            $this->SaveState($orig, $state);
            $this->SetBuffer('Selected', '[]');
            $this->PublishValues();
            $this->RefreshForm();
            $labels = ['off' => $this->T('Off'), 'stable' => 'Stable', 'beta' => 'Beta'];
            $text = $this->T('Auto update set to "%2$s" on %1$d device(s).', $done, $labels[$Mode]);
            foreach ($failed as $k => $why) {
                $text .= ' ' . $this->T('Failed: %s (%s).', $state[$k]['name'] ?? $k, $why);
                $this->LogMessage($this->T('%s: auto update not changed – %s', $state[$k]['name'] ?? $k, $why), KL_WARNING);
            }
            $this->ShowResult($text);
            return $done;
        } finally {
            IPS_SemaphoreLeave($key);
        }
    }

    private function AutoCalls(array $base, string $method, array $params): array
    {
        $calls = [];
        foreach ($base as $k => $b) {
            $calls[$k] = $b + ['method' => $method, 'params' => $params];
        }
        return $calls;
    }

    /** Gerät meldet „Already in progress“: es läuft schon ein Update – kein Fehler. */
    private function Busy(array $res): bool
    {
        return !$res['ok'] && stripos((string) ($res['msg'] ?? ''), 'in progress') !== false;
    }

    /** Gerät meldet „Not committed“: die eben installierte Firmware ist noch nicht bestätigt – gleich noch mal versuchen. */
    private function Settling(array $res): bool
    {
        return !$res['ok'] && stripos((string) ($res['msg'] ?? ''), 'not committed') !== false;
    }

    private function ErrorText(array $res): string
    {
        $map = ['offline' => $this->T('not reachable'), 'auth_missing' => $this->T('Password missing'), 'auth_wrong' => $this->T('Wrong password')];
        return $map[$res['err']] ?? ($res['msg'] !== '' ? $res['msg'] : $this->T('Error'));
    }

    // ---------------------------------------------------------------- Updates

    private function StartUpdate(string $host, ?string &$message): bool
    {
        $k = $this->HostKey($host);
        $row = null;
        foreach ($this->DeviceRows() as $r) {
            if ($this->HostKey($r['Host']) === $k) {
                $row = $r;
                break;
            }
        }
        $state = $this->ReadState();
        $orig = $state;
        $e = $state[$k] ?? null;
        if ($row === null || $e === null) {
            $message = $this->T('%s: device is not saved or has not been checked yet.', $host);
            return false;
        }
        if ($e['upd_start'] > 0) {
            $message = $this->T('%s: update is already running.', $e['name']);
            return false;
        }
        if ($e['pending']) {
            $message = $this->T('%s: update is already scheduled and starts when the device next wakes up.', $e['name']);
            return true;
        }
        if ($e['avail'] === '' && $row['Battery'] && $e['err'] === 'sleep') {
            // Batteriegerät schläft, Update noch unbekannt: beim nächsten Aufwachen nachsehen und gleich starten
            $e['pending'] = true;
            $state[$k] = $e;
            $this->SaveState($orig, $state);
            $message = $this->T('%s: battery device is sleeping – when it next wakes up, the module looks for an update and starts it right away.', $e['name'] !== '' ? $e['name'] : $row['Host']);
            $this->LogMessage($message, KL_NOTIFY);
            return true;
        }
        if ($e['avail'] === '') {
            $message = $this->T('%s: no update known – press "Check now" first if needed.', $e['name']);
            return false;
        }
        $res = ['ok' => false, 'err' => 'offline', 'msg' => ''];
        if (!$row['Battery'] || $e['err'] !== 'sleep') {
            $res = $this->RpcBatch([$k => ['host' => $row['Host'], 'method' => 'Shelly.Update', 'params' => ['stage' => 'stable'],
                'timeout' => 20, 'password' => $this->PasswordFor($row), 'auth' => $e['auth']]])[$k];
        }
        if (!$res['ok'] && $row['Battery'] && $res['err'] === 'offline') {
            // Batteriegerät schläft: Update vormerken, es startet beim nächsten Aufwachen
            $e['pending'] = true;
            $e['online'] = false;
            $e['err'] = 'sleep';
            $state[$k] = $e;
            $this->SaveState($orig, $state);
            $message = $this->T('%s: battery device is sleeping – update to %s is scheduled and starts when it next wakes up.', $e['name'], $e['avail']);
            $this->LogMessage($message, KL_NOTIFY);
            return true;
        }
        if ($this->Settling($res)) {
            $message = $this->T('%s: the device is still finishing the last update – please start again in a minute or two.', $e['name']);
            $this->LogMessage($message, KL_NOTIFY);
            return false;
        }
        if (!$res['ok'] && !$this->Busy($res)) {   // „Already in progress“: Gerät aktualisiert schon – dann eben überwachen
            $e['err'] = $res['err'];
            $e['msg'] = $res['msg'];
            $state[$k] = $e;
            $this->SaveState($orig, $state);
            $message = $this->T('%s: update not started – %s', $e['name'], $this->StateText($e));
            $this->LogMessage($message, KL_WARNING);
            return false;
        }
        $busy = $this->Busy($res);
        $e = $this->MarkStarted($e, time());
        $e['upd_ext'] = $busy;   // lief schon (z. B. in der Weboberfläche gestartet) – im Verlauf „nicht über das Modul“
        $state[$k] = $e;
        $this->SaveState($orig, $state);
        $this->SetTimerInterval('Verify', self::VERIFY_SECONDS * 1000);
        $message = $busy ? $this->T('%s: update is already running in the device – the module is monitoring it.', $e['name'])
            : $this->T('%s: update to %s started. The device will restart shortly.', $e['name'], $e['avail']);
        $this->LogMessage($message, KL_NOTIFY);
        return true;
    }

    private function WorkQueue(): void
    {
        $queue = json_decode($this->GetBuffer('Queue'), true);
        if (!is_array($queue) || count($queue) === 0) {
            $this->SetTimerInterval('Queue', 0);
            return;
        }
        $host = (string) array_shift($queue);
        $this->SetBuffer('Queue', json_encode($queue));
        $this->SetTimerInterval('Queue', count($queue) > 0 ? max(5, $this->ReadPropertyInteger('UpdateGap')) * 1000 : 0);
        $this->StartUpdate($host, $message);
        $this->SendDebug('Update', (string) $message, 0);
        $this->RefreshForm();
    }

    /**
     * Push-Nachricht an die im Formular gewählte Kachel-Visualisierung (0 = abgeschaltet).
     * Titel höchstens 32, Text höchstens 256 Zeichen (Vorgabe von VISU_PostNotification).
     */
    protected function Notify(string $title, string $text): bool
    {
        $visu = $this->ReadPropertyInteger('NotifyVisu');
        if ($visu < 10000) {
            return false;
        }
        if (mb_strlen($text) > 256) {
            $text = mb_substr($text, 0, 253) . ' …';
        }
        try {
            if (!IPS_InstanceExists($visu) || !function_exists('VISU_PostNotification')) {
                throw new Exception($this->T('selected visualization not found'));
            }
            $result = @VISU_PostNotification($visu, mb_substr($title, 0, 32), $text, 'Info', 0);
            if ($result === false) {
                throw new Exception($this->T('the visualization rejected the message'));
            }
            return true;
        } catch (Throwable $t) {
            $this->LogMessage($this->T('Notification not sent: %s', $t->getMessage()), KL_WARNING);
            return false;
        }
    }

    /** Wartezeit (Sekunden) zwischen erkanntem Zwischenschritt und erneutem Anstoß. */
    protected function StepWait(): int
    {
        return 50;
    }

    private function UpdatesRunning(): bool
    {
        $queue = json_decode($this->GetBuffer('Queue'), true);
        if (is_array($queue) && count($queue) > 0) {
            return true;
        }
        foreach ($this->ReadState() as $e) {
            // Batteriegeräte schlafen nach dem Update meist gleich wieder: danach bestätigt das Wach-Signal oder die nächste Prüfung
            if ($e['upd_start'] > 0 && (!$e['battery'] || time() - $e['upd_start'] <= self::VERIFY_MAX)) {
                return true;
            }
            if (!$e['battery'] && $e['chain_until'] >= time()) {
                return true;   // Folge-Update-Fenster: weiter jede Minute nachsehen
            }
        }
        return false;
    }

    // ------------------------------------------------------------------- mDNS

    /** @return array<string,string>|null Name => IPv4, null = DNS-SD nicht vorhanden */
    /**
     * Adressen aus der Netzwerksuche (DNS-SD/mDNS) von Symcon: Dienst _shelly._tcp und _http._tcp (Namen „shelly…“),
     * alle IPv4-Adressen. null = keine DNS-SD-Instanz. Ergebnis: Adresse => Name aus der Suche.
     */
    protected function QueryMdns(): ?array
    {
        $ids = IPS_GetInstanceListByModuleID(self::DNSSD_GUID);
        if (count($ids) === 0 || !function_exists('ZC_QueryServiceType')) {
            return null;
        }
        $dns = $ids[0];
        $found = [];
        $names = 0;
        foreach (['_shelly._tcp' => false, '_http._tcp' => true] as $type => $filter) {
            $services = @ZC_QueryServiceType($dns, $type, '');
            if (!is_array($services)) {
                continue;
            }
            foreach ($services as $service) {
                $name = (string) ($service['Name'] ?? '');
                if ($name === '' || ($filter && stripos($name, 'shelly') !== 0)) {
                    continue;
                }
                $names++;
                $details = @ZC_QueryService($dns, $name, (string) ($service['Type'] ?? $type), (string) ($service['Domain'] ?? 'local.'));
                foreach (is_array($details) ? $details : [] as $d) {
                    foreach ((array) ($d['IPv4'] ?? []) as $ip) {
                        if ((string) $ip !== '') {
                            $found[(string) $ip] = $found[(string) $ip] ?? $name;
                        }
                    }
                }
            }
        }
        $this->SendDebug('mDNS', $names . ' Einträge, ' . count($found) . ' Adressen: ' . json_encode($found), 0);
        return $found;
    }

    // ------------------------------------------------------------------- HTTP

    /**
     * Mehrere RPC-Aufrufe gleichzeitig. Verlangt ein Gerät eine Anmeldung (401), wird der Aufruf
     * mit Digest-Anmeldung (SHA-256) wiederholt.
     * @return array<string,array{ok:bool,result:mixed,err:string,msg:string}>
     */
    private function RpcBatch(array $calls): array
    {
        $out = [];
        if (count($calls) === 0) {
            return $out;
        }
        $fail = static fn (string $err, string $msg = ''): array => ['ok' => false, 'result' => null, 'err' => $err, 'msg' => $msg];

        // Runde 0: Geräte mit Passwortschutz antworten ohne Anmeldung sofort mit 401 und der Aufgabe (nonce).
        // So laufen danach alle eigentlichen Abfragen in EINER gemeinsamen Runde statt nacheinander.
        $headers = [];
        $probe = [];
        foreach ($calls as $k => $call) {
            $headers[$k] = '';
            if (!empty($call['auth'])) {
                $probe[$k] = $this->RpcRequest(['timeout' => 5] + $call, '');
            }
        }
        foreach ($this->HttpBatch($probe) as $k => $res) {
            if ($res['code'] === 401) {
                $r = $this->AnswerChallenge($res['auth'], (string) $calls[$k]['password']);
                if ($r['err'] !== '') {
                    $out[$k] = $fail($r['err'], $r['msg']);
                } else {
                    $headers[$k] = $r['header'];
                }
            } elseif ($res['code'] === 200) {
                $out[$k] = $this->RpcResult($res);   // Schutz inzwischen abgeschaltet: Antwort ist schon da
            }
            // sonst (Zeitüberschreitung o. Ä.): in Runde 1 normal versuchen
        }

        // Runde 1: alle Abfragen gleichzeitig
        $requests = [];
        foreach ($calls as $k => $call) {
            if (!isset($out[$k])) {
                $requests[$k] = $this->RpcRequest($call, $headers[$k]);
            }
        }
        $retry = [];
        foreach ($this->HttpBatch($requests) as $k => $res) {
            if ($res['code'] !== 401) {
                $out[$k] = $this->RpcResult($res);
            } elseif ($headers[$k] !== '') {
                $out[$k] = $fail('auth_wrong');
            } else {
                // Gerät verlangt doch eine Anmeldung (z. B. Schutz neu eingeschaltet)
                $r = $this->AnswerChallenge($res['auth'], (string) $calls[$k]['password']);
                if ($r['err'] !== '') {
                    $out[$k] = $fail($r['err'], $r['msg']);
                } else {
                    $retry[$k] = $this->RpcRequest($calls[$k], $r['header']);
                }
            }
        }
        foreach ($this->HttpBatch($retry) as $k => $res) {
            $out[$k] = $res['code'] === 401 ? $fail('auth_wrong') : $this->RpcResult($res);
        }
        return $out;
    }

    /** @return array{header:string,err:string,msg:string} */
    private function AnswerChallenge(string $challenge, string $password): array
    {
        if ($password === '') {
            return ['header' => '', 'err' => 'auth_missing', 'msg' => ''];
        }
        $header = $this->DigestHeader($challenge, $password);
        if ($header === '') {
            return ['header' => '', 'err' => 'rpc', 'msg' => $this->T('Login: unknown method')];
        }
        return ['header' => $header, 'err' => '', 'msg' => ''];
    }

    private function RpcRequest(array $call, string $authHeader): array
    {
        $frame = ['id' => 1, 'method' => $call['method']];
        if (count($call['params']) > 0) {
            $frame['params'] = $call['params'];
        }
        return [
            'url'     => 'http://' . $call['host'] . '/rpc',
            'post'    => json_encode($frame),
            'headers' => $authHeader !== '' ? ['Authorization: ' . $authHeader] : [],
            'timeout' => $call['timeout']
        ];
    }

    private function RpcResult(array $res): array
    {
        if ($res['code'] === 0) {
            return ['ok' => false, 'result' => null, 'err' => 'offline', 'msg' => ''];
        }
        $data = $this->DecodeJson($res['body']);
        if (!is_array($data)) {
            return ['ok' => false, 'result' => null, 'err' => 'rpc', 'msg' => 'HTTP ' . $res['code']];
        }
        if (isset($data['error'])) {
            $msg = is_array($data['error']) ? (string) ($data['error']['message'] ?? json_encode($data['error'])) : (string) $data['error'];
            return ['ok' => false, 'result' => null, 'err' => 'rpc', 'msg' => $msg];
        }
        return ['ok' => true, 'result' => $data['result'] ?? null, 'err' => '', 'msg' => ''];
    }

    /** Authorization-Kopfzeile nach RFC 7616 (Digest, SHA-256, qop=auth) aus der 401-Antwort des Geräts. */
    private function DigestHeader(string $challenge, string $password): string
    {
        if (stripos($challenge, 'Digest') === false
            || !preg_match('/realm="?([^",]+)"?/i', $challenge, $realm)
            || !preg_match('/nonce="?([^",]+)"?/i', $challenge, $nonce)) {
            return '';
        }
        if (preg_match('/algorithm="?([^",\s]+)"?/i', $challenge, $algo) && strtoupper($algo[1]) !== 'SHA-256') {
            return '';
        }
        $user = 'admin';
        $nc = '00000001';
        $cnonce = bin2hex(random_bytes(8));
        $ha1 = hash('sha256', $user . ':' . $realm[1] . ':' . $password);
        $ha2 = hash('sha256', 'POST:/rpc');
        $response = hash('sha256', $ha1 . ':' . $nonce[1] . ':' . $nc . ':' . $cnonce . ':auth:' . $ha2);
        return 'Digest username="' . $user . '", realm="' . $realm[1] . '", nonce="' . $nonce[1] . '", uri="/rpc", '
            . 'cnonce="' . $cnonce . '", nc=' . $nc . ', qop=auth, response="' . $response . '", algorithm=SHA-256';
    }

    /**
     * Mehrere HTTP-Abfragen gleichzeitig (damit viele Geräte nicht nacheinander abgewartet werden).
     * @param array<string,array{url:string,post?:string,headers?:array,timeout?:int}> $requests
     * @return array<string,array{code:int,body:string,auth:string}>
     */
    protected function HttpBatch(array $requests): array
    {
        $out = [];
        if (count($requests) === 0) {
            return $out;
        }
        $mh = curl_multi_init();
        $handles = [];
        foreach ($requests as $k => $r) {
            $ch = curl_init($r['url']);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER         => true,
                CURLOPT_NOSIGNAL       => true,
                CURLOPT_CONNECTTIMEOUT_MS => (int) ($r['connect_ms'] ?? 3000),
                CURLOPT_TIMEOUT           => (int) ($r['timeout'] ?? 5)
            ];
            if (isset($r['post'])) {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = $r['post'];
                $opts[CURLOPT_HTTPHEADER] = array_merge(['Content-Type: application/json'], $r['headers'] ?? []);
            }
            curl_setopt_array($ch, $opts);
            curl_multi_add_handle($mh, $ch);
            $handles[$k] = $ch;
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        foreach ($handles as $k => $ch) {
            $raw = (string) curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $headers = substr($raw, 0, $headerSize);
            $body = (string) substr($raw, $headerSize);
            $auth = preg_match('/^WWW-Authenticate:\s*(.+)$/mi', $headers, $m) ? trim($m[1]) : '';
            $out[(string) $k] = ['code' => $code, 'body' => $body, 'auth' => $auth];
            $what = isset($requests[$k]['post']) ? ' ' . $requests[$k]['post'] : '';
            if (empty($requests[$k]['quiet']) || $code === 200) {   // bei der Bereichssuche nur Treffer ins Debug
                $this->SendDebug($requests[$k]['url'] . $what, 'HTTP ' . $code . ' ' . ($code === 0 ? curl_error($ch) : $body), 0);
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    private function DecodeJson(string $body): ?array
    {
        $json = json_decode($body, true);
        if ($json === null && $body !== '') {
            $json = json_decode(mb_convert_encoding($body, 'UTF-8', 'Windows-1252'), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return is_array($json) ? $json : null;
    }

    // ------------------------------------------------------- Liste und Merker

    /** Geräte aus der Einstellung, bereinigt und ohne doppelte Adressen. */
    private function DeviceRows(): array
    {
        $raw = json_decode($this->ReadPropertyString('Devices'), true);
        $rows = [];
        if (!is_array($raw)) {
            return $rows;
        }
        foreach ($raw as $r) {
            $host = $this->CleanHost((string) ($r['Host'] ?? ''));
            $k = $this->HostKey($host);
            if ($host === '' || isset($rows[$k])) {
                continue;
            }
            $rows[$k] = [
                'Active'      => (bool) ($r['Active'] ?? true),
                'Host'        => $host,
                'OwnPassword' => (bool) ($r['OwnPassword'] ?? false),
                'Password'    => (string) ($r['Password'] ?? ''),
                'Battery'     => (bool) ($r['Battery'] ?? false),
                'WakeVar'     => (int) ($r['WakeVar'] ?? 0),
                'OwnName'     => trim((string) ($r['OwnName'] ?? '')),
                'Instance'    => (int) ($r['Instance'] ?? 0)
            ];
        }
        // Name nur im Modul + Instanz stehen seit Build 37 im Attribut „Names“ (nach Geräte-ID, sonst nach Adresse);
        // ältere Einträge aus der Geräteliste gelten weiter, bis das Attribut einen Wert hat
        $names = $this->NamesData();
        $ids = $this->RawIds();
        foreach ($rows as $k => $row) {
            $entry = $names[$ids[$k] ?? ''] ?? $names['host:' . $k] ?? null;
            if (is_array($entry)) {
                $rows[$k]['OwnName'] = trim((string) ($entry['own'] ?? ''));
                $rows[$k]['Instance'] = (int) ($entry['inst'] ?? 0);
            }
        }
        return array_values($rows);
    }

    /**
     * Fremde Objekte als Referenz anmelden (Symcon warnt dann, bevor sie gelöscht werden):
     * gewählte Visualisierung, verknüpfte Instanzen und die Wach-Signale der Batteriegeräte.
     * @return int[] Wach-Signale
     */
    private function SyncReferences(): array
    {
        $visu = $this->ReadPropertyInteger('NotifyVisu');
        $wanted = $visu >= 10000 ? [$visu] : [];
        $wake = [];
        foreach ($this->DeviceRows() as $row) {
            if ($row['Instance'] >= 10000) {
                $wanted[] = $row['Instance'];   // verknüpfte Symcon-Instanz (nur der Name wird gelesen)
            }
            if ($row['Active'] && $row['Battery'] && $row['WakeVar'] >= 10000) {
                $wanted[] = $row['WakeVar'];
                $wake[] = $row['WakeVar'];
            }
        }
        $wanted = array_values(array_unique($wanted));
        $known = $this->GetReferenceList();
        foreach ($known as $ref) {
            if (!in_array($ref, $wanted, true)) {
                $this->UnregisterReference($ref);
            }
        }
        foreach ($wanted as $ref) {
            if (!in_array($ref, $known, true)) {
                $this->RegisterReference($ref);
            }
        }
        return $wake;
    }

    private function NamesData(): array
    {
        $d = json_decode($this->ReadAttributeString('Names'), true);
        return is_array($d) ? $d : [];
    }

    /** Geräte-ID je Adresse aus dem gespeicherten Zustand (ohne ReadState – das ruft DeviceRows auf). */
    private function RawIds(): array
    {
        $st = json_decode($this->ReadAttributeString('State'), true);
        $ids = [];
        foreach (is_array($st) ? $st : [] as $k => $e) {
            if (is_array($e) && ($e['id'] ?? '') !== '') {
                $ids[(string) $k] = (string) $e['id'];
            }
        }
        return $ids;
    }

    /** Name nur im Modul und Instanz für ein Gerät speichern (Schlüssel: Geräte-ID, solange unbekannt die Adresse). */
    private function StoreNameData(string $k, string $id, string $own, int $inst): void
    {
        $names = $this->NamesData();
        unset($names['host:' . $k]);
        $key = $id !== '' ? $id : 'host:' . $k;
        if ($own === '' && $inst < 10000) {
            $names[$key] = ['own' => '', 'inst' => 0];   // bewusst leer – Altwerte aus der Geräteliste gelten nicht mehr
        } else {
            $names[$key] = ['own' => $own, 'inst' => $inst >= 10000 ? $inst : 0];
        }
        $this->WriteAttributeString('Names', json_encode($names));
    }

    /** Einmalig: eigene Namen/Instanzen aus der Geräteliste (bis Build 36) ins Attribut übernehmen. */
    private function MigrateNames(): void
    {
        $raw = json_decode($this->ReadPropertyString('Devices'), true);
        $names = $this->NamesData();
        $ids = $this->RawIds();
        $changed = false;
        foreach (is_array($raw) ? $raw : [] as $r) {
            $own = trim((string) ($r['OwnName'] ?? ''));
            $inst = (int) ($r['Instance'] ?? 0);
            $host = $this->CleanHost((string) ($r['Host'] ?? ''));
            if ($host === '' || ($own === '' && $inst < 10000)) {
                continue;
            }
            $k = $this->HostKey($host);
            $key = ($ids[$k] ?? '') !== '' ? $ids[$k] : 'host:' . $k;
            if (!isset($names[$key]) && !isset($names['host:' . $k])) {
                if ($own === '' && $inst >= 10000 && IPS_InstanceExists($inst)) {
                    // bis Build 35 zeigte eine verknüpfte Instanz ihren Namen von selbst – damit die Anzeige bleibt, einmalig als eigenen Namen merken
                    $own = trim(IPS_GetName($inst));
                }
                $names[$key] = ['own' => $own, 'inst' => $inst >= 10000 ? $inst : 0];
                $changed = true;
            }
        }
        if ($changed) {
            $this->WriteAttributeString('Names', json_encode($names));
        }
    }

    private function ActiveRows(): array
    {
        return array_values(array_filter($this->DeviceRows(), static fn (array $r): bool => $r['Active']));
    }

    private function CleanHost(string $host): string
    {
        $host = trim($host);
        $host = (string) preg_replace('#^https?://#i', '', $host);
        return rtrim($host, '/');
    }

    private function HostKey(string $host): string
    {
        return strtolower($this->CleanHost($host));
    }

    private function PasswordFor(array $row): string
    {
        return $row['OwnPassword'] ? $row['Password'] : $this->ReadPropertyString('MasterPassword');
    }

    /**
     * Angezeigter Name: eigener Name (nur im Modul), sonst der Name aus dem Gerät.
     * Eine verknüpfte Symcon-Instanz ändert den Namen nicht – ihr Name kommt nur über „Name der Instanz übernehmen“ ins Spiel.
     * Der beste Weg bleibt, das Gerät in seiner Weboberfläche zu benennen – dann ist der Name überall gleich.
     */
    private function ShownName(?array $row, string $devName): string
    {
        if ($row !== null && $row['OwnName'] !== '') {
            return $row['OwnName'];
        }
        return $devName;
    }

    private function EmptyEntry(): array
    {
        return ['id' => '', 'name' => '', 'model' => '', 'gen' => 0, 'ver' => '', 'avail' => '', 'auth' => false,
            'online' => false, 'seen' => 0, 'checked' => 0, 'err' => '', 'msg' => '', 'note' => '',
            'auto' => '', 'auto_spec' => '', 'auto_jobs' => [],
            'slot' => -1, 'upd_start' => 0, 'upd_from' => '', 'upd_target' => '', 'upd_slot' => -1, 'upd_tries' => 0, 'upd_step' => 0,
            'upd_chain' => 0, 'upd_ext' => false, 'battery' => false, 'pending' => false, 'sure' => false, 'chain_until' => 0,
            'devname' => '', 'name_pending' => '', 'name_done' => 0, 'note_ts' => 0];
    }

    private function ReadState(): array
    {
        $state = json_decode($this->ReadAttributeString('State'), true);
        if (!is_array($state)) {
            return [];
        }
        $rows = [];
        foreach ($this->DeviceRows() as $row) {
            $rows[$this->HostKey($row['Host'])] = $row;
        }
        foreach ($state as $k => $e) {
            $e = is_array($e) ? $e : [];
            if (!array_key_exists('devname', $e)) {
                $e['devname'] = (string) ($e['name'] ?? '');   // Zustand vor Build 32: „name“ war der Gerätename
            }
            $e = array_merge($this->EmptyEntry(), $e);
            // Erledigt-Meldungen („Aktualisiert“, „Name geändert“) laufen nach der eingestellten Zeit ab
            if ($this->NoteIsDone($e['note']) && !$this->DoneFresh($e['note_ts'])) {
                $e['note'] = '';
                $e['note_ts'] = 0;
            }
            if ($e['name_done'] > 0 && !$this->DoneFresh($e['name_done'])) {
                $e['name_done'] = 0;
            }
            $e['name'] = $this->ShownName($rows[(string) $k] ?? null, $e['devname']);
            $state[$k] = $e;
        }
        return $state;
    }

    /**
     * Zustand speichern. Eine Abfrage dauert bis zu einer Minute; startet währenddessen jemand ein Update
     * (Knopf, Warteschlange, Haken), darf sie das beim Speichern nicht mit ihrem alten Stand überschreiben –
     * sonst geht der Start-Merker verloren und das Update erscheint im Verlauf als „von außen“ (Forum, demel42).
     * Darum: frisch lesen und je Feld zusammenführen – was ein anderer seit $orig geändert hat, bleibt stehen.
     */
    private function SaveState(array $orig, array $state): void
    {
        $lock = 'ShellyFWCheck' . $this->InstanceID . '_State';
        $locked = IPS_SemaphoreEnter($lock, 5000);
        try {
            $current = $this->ReadState();
            $out = [];
            foreach ($state as $k => $e) {
                if (isset($orig[$k]) && !isset($current[$k])) {
                    continue;   // inzwischen aus der Liste entfernt
                }
                if (isset($orig[$k], $current[$k])) {
                    foreach ($current[$k] as $f => $v) {
                        if ($v !== ($orig[$k][$f] ?? null)) {
                            $e[$f] = $v;
                        }
                    }
                }
                $out[$k] = $e;
            }
            foreach ($current as $k => $e) {
                if (!isset($out[$k]) && !isset($orig[$k])) {
                    $out[$k] = $e;   // inzwischen neu dazugekommen
                }
            }
            $this->WriteAttributeString('State', json_encode($out));
            $this->RekeyNames();
        } finally {
            if ($locked) {
                IPS_SemaphoreLeave($lock);
            }
        }
    }

    /** Namen/Instanz, die noch nach Adresse gespeichert sind, auf die inzwischen bekannte Geräte-ID umschlüsseln (übersteht IP-Wechsel). */
    private function RekeyNames(): void
    {
        $names = $this->NamesData();
        $ids = $this->RawIds();
        $changed = false;
        foreach ($names as $key => $entry) {
            if (str_starts_with((string) $key, 'host:') && ($ids[substr((string) $key, 5)] ?? '') !== '') {
                $id = $ids[substr((string) $key, 5)];
                if (!isset($names[$id])) {
                    $names[$id] = $entry;
                }
                unset($names[$key]);
                $changed = true;
            }
        }
        if ($changed) {
            $this->WriteAttributeString('Names', json_encode($names));
        }
    }

    /** Text in der Sprache von Symcon (Übersetzungen in locale.json), Platzhalter wie bei sprintf. */
    private function T(string $text, ...$args): string
    {
        $text = $this->Translate($text);
        return count($args) > 0 ? vsprintf($text, $args) : $text;
    }

    /** Erledigt-Meldung noch anzeigen? Einstellung „Erledigt-Meldungen anzeigen für“ (Stunden, 0 = dauerhaft); ohne Zeitpunkt bleibt sie stehen, bis StampDone() ihn nachträgt. */
    private function DoneFresh(int $ts): bool
    {
        $hours = $this->ReadPropertyInteger('DoneKeep');
        return $hours <= 0 || $ts <= 0 || time() - $ts <= $hours * 3600;
    }

    /**
     * „Aktualisiert“-Meldungen aus Builds vor 40 haben keinen Zeitpunkt: einmalig „jetzt“ eintragen,
     * damit sie nach dem Modul-Update nicht sofort verschwinden, sondern ab jetzt die eingestellte Zeit stehen bleiben.
     */
    private function StampDone(): void
    {
        $lock = 'ShellyFWCheck' . $this->InstanceID . '_State';
        $locked = IPS_SemaphoreEnter($lock, 5000);
        try {
            $state = json_decode($this->ReadAttributeString('State'), true);
            $changed = false;
            foreach (is_array($state) ? $state : [] as $k => $e) {
                if (is_array($e) && $this->NoteIsDone((string) ($e['note'] ?? '')) && (int) ($e['note_ts'] ?? 0) <= 0) {
                    $state[$k]['note_ts'] = time();
                    $changed = true;
                }
            }
            if ($changed) {
                $this->WriteAttributeString('State', json_encode($state));
            }
        } finally {
            if ($locked) {
                IPS_SemaphoreLeave($lock);
            }
        }
    }

    /** Zusatz zum Status: vorgemerkter bzw. beim Aufwachen geschriebener Name. */
    private function NameSuffix(array $e): string
    {
        if ($e['name_pending'] !== '') {
            return ' · ' . $this->T('name "%s" scheduled', $e['name_pending']);
        }
        return $e['name_done'] > 0 ? ' · ' . $this->T('name changed (%s)', $this->When($e['name_done'])) : '';
    }

    /** Farbe der Zeile: wie StateKind, zusätzlich blau bei vorgemerktem und grün bei gerade geschriebenem Namen. */
    private function RowKind(array $e): int
    {
        $kind = $this->StateKind($e);
        if ($kind === 0 && $e['name_pending'] !== '') {
            return 2;
        }
        return $kind === 0 && $e['name_done'] > 0 ? 4 : $kind;
    }

    /**
     * „Erledigt-Meldungen leeren“: „Aktualisiert (von …)“ und „Name geändert“ sofort entfernen –
     * für die angehakten Geräte (JSON-Liste der Adressen) oder für alle ('all'). Der Update-Verlauf bleibt.
     */
    private function ClearDone(string $hosts): void
    {
        $only = null;
        if ($hosts !== 'all') {
            $list = json_decode($hosts, true);
            $only = array_map(fn ($h): string => $this->HostKey((string) $h), is_array($list) ? $list : []);
            if (count($only) === 0) {
                $this->ShowResult($this->T('Nothing selected – tick the "Select" column in the overview.'));
                return;
            }
        }
        $state = $this->ReadState();
        $orig = $state;
        $n = 0;
        foreach ($state as $k => $e) {
            if ($only !== null && !in_array((string) $k, $only, true)) {
                continue;
            }
            if ($this->NoteIsDone($e['note']) || $e['name_done'] > 0) {
                if ($this->NoteIsDone($e['note'])) {
                    $state[$k]['note'] = '';
                    $state[$k]['note_ts'] = 0;
                }
                $state[$k]['name_done'] = 0;
                $n++;
            }
        }
        if ($n > 0) {
            $this->SaveState($orig, $state);
            $this->PublishValues();
            $this->RefreshForm();
        }
        $this->ShowResult($n > 0 ? $this->T('"Done" messages cleared for %d device(s).', $n) : $this->T('No "done" messages to clear.'));
    }

    /** Merker „gerade aktualisiert“? (zweite Form: Merker aus Build 11 und älter) */
    private function NoteIsDone(string $note): bool
    {
        return strpos($note, 'done|') === 0 || strpos($note, 'Aktualisiert') === 0;
    }

    /** Gespeicherter Merker (Kürzel|Angabe) als lesbarer Text. */
    private function NoteText(string $note): string
    {
        [$code, $arg] = array_pad(explode('|', $note, 2), 2, '');
        switch ($code) {
            case 'done':
                return $this->T('Updated (from %s)', $arg);
            case 'unconfirmed':
                return $this->T('Not confirmed – please start again');
            case 'unreachable':
                return $this->T('Not confirmed – device offline');
            case 'stepfail':
                return $this->T('Next step not started') . ($arg !== '' ? ': ' . $arg : '');
        }
        return $note;   // Merker aus Build 11 und älter stehen schon als Text da
    }

    /** Zeitpunkt kurz: heute nur Uhrzeit, sonst mit Datum. */
    private function When(int $ts): string
    {
        return date('Y-m-d', $ts) === date('Y-m-d') ? date('H:i', $ts) : date('d.m. H:i', $ts);
    }

    private function StateText(array $e): string
    {
        if ($e['upd_start'] > 0) {
            $parts = [];
            if ($e['upd_chain'] > 0) {
                $parts[] = $this->T('Follow-up update');
            }
            if ($e['upd_tries'] > 1) {
                $parts[] = $this->T('Step %d', $e['upd_tries']);
            }
            $parts[] = $this->T('since %s', $this->When($e['upd_start']));
            if ($e['battery'] && !$e['online']) {
                $parts[] = $this->T('confirmed on wake-up');
            }
            return $this->T('Update running') . ' (' . implode(', ', $parts) . ')';
        }
        if ($e['pending']) {
            return $e['avail'] !== '' ? $this->T('Scheduled – starts on wake-up') : $this->T('Scheduled – checks on wake-up');
        }
        if ($e['err'] === 'sleep' && $e['avail'] === '' && $this->NoteIsDone($e['note'])) {
            return $this->NoteText($e['note']) . ', ' . $this->T('asleep');
        }
        if ($e['err'] === 'sleep' && $e['avail'] !== '') {
            return $this->T('Asleep – update available (awake %s)', $this->When($e['seen']));
        }
        switch ($e['err']) {
            case 'offline':
                return $e['seen'] > 0 ? $this->T('Not reachable (last seen %s)', $this->When($e['seen'])) : $this->T('Not reachable');
            case 'sleep':
                return $e['seen'] > 0 ? $this->T('Asleep (awake %s)', $this->When($e['seen']))
                    : $this->T('Asleep (never awake yet)');
            case 'gen1':
                return $this->T('Gen1 – not supported');
            case 'auth_missing':
                return $this->T('Password missing');
            case 'auth_wrong':
                return $this->T('Wrong password');
            case 'rpc':
                return $this->T('Error: %s', $e['msg']);
        }
        if ($e['checked'] === 0) {
            return $this->T('Not checked yet');
        }
        if ($e['note'] !== '' && $e['avail'] === '') {
            return $this->NoteText($e['note']);
        }
        if ($e['battery'] && $e['avail'] === '' && !$e['sure']) {
            return $this->T('No update reported (uncertain)');
        }
        if ($e['avail'] !== '') {
            if ($this->NoteIsDone($e['note'])) {
                return $this->T('Another update available');
            }
            return $e['note'] !== '' ? $this->NoteText($e['note']) : $this->T('Update available');
        }
        return $this->T('Up to date');
    }

    /** 0 normal, 1 Update verfügbar, 2 Update läuft, 3 Fehler, 4 gerade aktualisiert */
    private function StateKind(array $e): int
    {
        if ($e['upd_start'] > 0 || $e['pending']) {
            return 2;
        }
        if ($e['err'] === 'sleep') {
            return $e['avail'] !== '' ? 1 : ($this->NoteIsDone($e['note']) ? 4 : 0);
        }
        if ($e['err'] !== '') {
            return 3;
        }
        if ($e['avail'] !== '') {
            return 1;
        }
        return $this->NoteIsDone($e['note']) ? 4 : 0;
    }

    /** Zeilen der Einstell-Liste „Geräte verwalten“: nur gespeicherte Spalten + Name (ändert sich durch Abfragen nie). */
    private function ConfigRows(array $rows): array
    {
        $state = $this->ReadState();
        $list = [];
        foreach ($rows as $row) {
            $e = $state[$this->HostKey($row['Host'])] ?? $this->EmptyEntry();
            $list[] = [
                'Active'      => $row['Active'],
                'Name'        => $e['name'],
                'Host'        => $row['Host'],
                'OwnPassword' => $row['OwnPassword'],
                'Password'    => $row['Password'],
                'Battery'     => $row['Battery'],
                'WakeVar'     => $row['WakeVar'],
                'rowColor'    => ''
            ];
        }
        return $list;
    }

    /** Zeilen der Übersicht (reine Anzeige, gehört nicht zu den Einstellungen). */
    /**
     * Haken der Übersicht. Vorgemerkte Batteriegeräte stehen mit Haken da: Haken heraus = Vormerkung sofort aufheben.
     * Alle anderen Haken werden nur gemerkt (für die Knöpfe), damit sie eine Auffrischung der Liste überstehen.
     */
    private function SelectRows(string $value): void
    {
        $hosts = json_decode($value, true);
        $ticked = is_array($hosts) ? array_values(array_map([$this, 'HostKey'], array_map('strval', $hosts))) : [];
        $state = $this->ReadState();
        $orig = $state;
        $cancelled = [];
        foreach ($this->ActiveRows() as $row) {
            $k = $this->HostKey($row['Host']);
            if (!isset($state[$k]) || !$state[$k]['pending']) {
                continue;
            }
            if (in_array($k, $ticked, true)) {
                $ticked = array_values(array_diff($ticked, [$k]));   // bleibt vorgemerkt, zählt nicht als Auswahl für die Knöpfe
            } else {
                $state[$k]['pending'] = false;
                $cancelled[] = $state[$k]['name'] !== '' ? $state[$k]['name'] : $row['Host'];
            }
        }
        $this->SetBuffer('Selected', json_encode($ticked));
        if (count($cancelled) > 0) {
            $this->SaveState($orig, $state);
            $text = $this->T('Scheduled update cancelled: %s', implode(', ', $cancelled));
            $this->LogMessage($text, KL_NOTIFY);
            $this->ShowResult($text);
            $this->RefreshForm();
        }
    }

    private function StatusRows(array $rows): array
    {
        $state = $this->ReadState();
        $colors = [0 => '', 1 => '#FFFFC0', 2 => '#C0C0FF', 3 => '#FFC0C0', 4 => '#C0FFC0'];
        $selected = json_decode($this->GetBuffer('Selected'), true);
        $selected = is_array($selected) ? $selected : [];
        $list = [];
        foreach ($rows as $row) {
            if (!$row['Active']) {
                continue;
            }
            $k = $this->HostKey($row['Host']);
            $e = $state[$k] ?? $this->EmptyEntry();
            // Haken bei erreichbaren Geräten – und bei schlafenden Batteriegeräten (Update wird dann vorgemerkt)
            // schlafende Batteriegeräte auch, wenn sie noch nie wach waren: Erkennen, Prüfen und Update laufen dann beim ersten Aufwachen
            $can = (($e['online'] && $e['err'] === '' && $e['gen'] >= 2) || ($row['Battery'] && $e['err'] === 'sleep')) && !$e['pending'];
            $list[] = [
                // vorgemerkt: Haken gesetzt – herausnehmen hebt die Vormerkung auf
                'Select'    => $e['pending'] || ($can && in_array($k, $selected, true)),
                'editable'  => $can || ($e['pending'] && $e['upd_start'] === 0),
                'Name'      => $e['name'],
                'Host'      => $row['Host'],
                'Model'     => $e['model'],
                'Installed' => $e['ver'],
                'Available' => $e['avail'],
                'Auto'      => $this->AutoText($e),
                'Auth'      => $this->AuthText($e),
                'Inst'      => $row['Instance'] >= 10000 && IPS_InstanceExists($row['Instance']) ? IPS_GetName($row['Instance']) : '',
                'State'     => $this->StateText($e) . $this->NameSuffix($e),
                'rowColor'  => $colors[$this->RowKind($e)]
            ];
        }
        return $list;
    }

    /** Passwortschutz der Weboberfläche (auth_en aus /shelly, bei jeder Prüfung gelesen); leer, solange das Gerät noch nie geantwortet hat. */
    private function AuthKnown(array $e): bool
    {
        return $e['id'] !== '' && $e['gen'] >= 2;
    }

    private function AuthText(array $e): string
    {
        return !$this->AuthKnown($e) ? '' : ($e['auth'] ? $this->T('yes') : $this->T('none'));
    }

    private function Counts(): array
    {
        $state = $this->ReadState();
        $c = ['total' => 0, 'updates' => 0, 'offline' => 0, 'running' => 0, 'ok' => 0, 'sleeping' => 0, 'noauth' => 0, 'names' => []];
        foreach ($this->ActiveRows() as $row) {
            $c['total']++;
            $e = $state[$this->HostKey($row['Host'])] ?? null;
            if ($e === null) {
                continue;
            }
            if ($this->AuthKnown($e) && !$e['auth']) {
                $c['noauth']++;
            }
            if ($e['upd_start'] > 0) {
                $c['running']++;
            } elseif ($e['err'] === 'offline') {
                $c['offline']++;
            } elseif (($e['err'] === '' || $e['err'] === 'sleep') && $e['avail'] !== '') {
                $c['updates']++;
                $c['names'][] = $e['name'];
            } elseif ($e['err'] === 'sleep') {
                $c['sleeping']++;
            } elseif ($e['err'] === '' && $e['checked'] > 0) {
                $c['ok']++;
            }
        }
        sort($c['names'], SORT_NATURAL | SORT_FLAG_CASE);
        return $c;
    }

    private function OverviewText(): string
    {
        $c = $this->Counts();
        if ($c['total'] === 0) {
            return $this->T('No devices yet – that is why "Instance is inactive" is shown above. Open "Manage devices" and press "Search devices on the network" (or add them by hand there), then "Apply changes" – after that the instance is active.');
        }
        $last = $this->ReadAttributeInteger('LastCheck');
        $parts = ['● ' . $this->T('%d devices', $c['total'])];
        if ($last === 0) {
            return $parts[0] . '  ·  ' . $this->T('not checked yet – the first check starts by itself in a moment');
        }
        $problems = $c['total'] - $c['updates'] - $c['running'] - $c['offline'] - $c['ok'] - $c['sleeping'];
        $parts[] = $c['updates'] > 0 ? $this->T('%d with update', $c['updates'])
            : ($c['ok'] + $c['sleeping'] === $c['total'] ? $this->T('all up to date') : $this->T('no update'));
        if ($problems > 0) {
            $parts[] = $this->T('%d with error', $problems);
        }
        if ($c['sleeping'] > 0) {
            $parts[] = $this->T('%d sleeping', $c['sleeping']);
        }
        if ($c['running'] > 0) {
            $parts[] = $this->T('%d update(s) running', $c['running']);
        }
        if ($c['offline'] > 0) {
            $parts[] = $this->T('%d not reachable', $c['offline']);
        }
        if ($c['noauth'] > 0) {
            $parts[] = $this->T('%d without password', $c['noauth']);
        }
        $parts[] = $this->T('last check %s', date('d.m. H:i', $last));
        return implode('  ·  ', $parts);
    }

    // ---------------------------------------------------------------- Ausgabe

    private function PublishValues(): void
    {
        $c = $this->Counts();
        $last = $this->ReadAttributeInteger('LastCheck');
        $this->SetValueIfChanged('UpdatesAvailable', $c['updates']);
        $this->SetValueIfChanged('DevicesTotal', $c['total']);
        $this->SetValueIfChanged('DevicesOffline', $c['offline']);
        $this->SetValueIfChanged('UpdateNames', implode(', ', $c['names']));
        $this->SetValueIfChanged('LastCheck', $last > 0 ? date('d.m.Y H:i', $last) : '');
        if (@$this->GetIDForIdent('Table')) {
            $this->SetValueIfChanged('Table', $this->BuildTable());
        }
    }

    private function BuildTable(): string
    {
        $state = $this->ReadState();
        $items = [];
        foreach ($this->ActiveRows() as $row) {
            $e = $state[$this->HostKey($row['Host'])] ?? $this->EmptyEntry();
            $items[] = [$this->StateKind($e), $e['name'] !== '' ? $e['name'] : $row['Host'], $e];
        }
        // Reihenfolge: Update läuft, Update verfügbar, Fehler, Rest – jeweils nach Name
        $rank = [2 => 0, 1 => 1, 3 => 2, 4 => 3, 0 => 4];
        usort($items, static fn (array $a, array $b): int => [$rank[$a[0]], strtolower($a[1])] <=> [$rank[$b[0]], strtolower($b[1])]);
        $colors = [0 => '', 1 => '#E0A800', 2 => '#4A90D9', 3 => '#D9534F', 4 => '#3C9A3C'];
        $cell = 'padding:4px 10px;text-align:left;border-bottom:1px solid rgba(128,128,128,0.3);';
        $html = '<table style="width:100%;border-collapse:collapse;font-size:0.9em;"><tr>';
        foreach ([$this->T('Device'), $this->T('Model'), $this->T('Installed'), $this->T('Available'), $this->T('Auto update'), $this->T('Status')] as $head) {
            $html .= '<th style="' . $cell . '">' . $head . '</th>';
        }
        $html .= '</tr>';
        foreach ($items as [$kind, $name, $e]) {
            $style = $colors[$kind] !== '' ? 'color:' . $colors[$kind] . ';font-weight:bold;' : '';
            $html .= '<tr>';
            foreach ([$name, $e['model'], $e['ver'], $e['avail'] !== '' ? $e['avail'] : '–', $this->AutoText($e)] as $text) {
                $html .= '<td style="' . $cell . '">' . htmlspecialchars((string) $text) . '</td>';
            }
            $html .= '<td style="' . $cell . $style . '">' . htmlspecialchars($this->StateText($e) . $this->NameSuffix($e)) . '</td></tr>';
        }
        return $html . '</table>';
    }

    private function RefreshForm(): void
    {
        $this->UpdateFormField('Overview', 'caption', $this->OverviewText());
        // Nur die Übersicht auffrischen – die Einstell-Liste „Devices“ bleibt unberührt,
        // sonst meldet Symcon nach jeder Abfrage „ungespeicherte Änderungen“.
        $this->UpdateFormField('Status', 'values', json_encode($this->StatusRows($this->DeviceRows())));
    }

    /**
     * Rückmeldung im Formular: immer in der Zeile über der Übersicht, zusätzlich im Feld direkt beim Knopf,
     * wenn der in einem Abschnitt der Einstellungen sitzt ('SearchResult' bei der Suche, 'NotifyResult' bei der Test-Nachricht).
     */
    private function ShowResult(string $text, string $also = ''): void
    {
        $line = date('H:i:s') . '  ' . $text;
        $this->UpdateFormField('Result', 'caption', $line);
        if ($also !== '') {
            $this->UpdateFormField($also, 'caption', $line);
        }
    }

    /**
     * Höhe einer Liste in Zeilen: so viele, wie Einträge da sind – damit man in der Liste nicht noch einmal scrollen muss.
     * Nach oben begrenzt, sonst wird das Formular bei sehr vielen Geräten endlos.
     */
    private function ListRows(int $entries, int $min = 5, int $max = self::LIST_ROWS_MAX): int
    {
        return max($min, min($max, $entries));
    }

    /** Titel der Abschnitte: Name – aktueller Stand, damit man zugeklappt sieht, was eingestellt ist. */
    private function DevicesTitle(array $rows): string
    {
        if (count($rows) === 0) {
            return $this->T('Manage devices – no devices yet');
        }
        if (count($rows) === 1) {
            return $this->T('Manage devices – 1 device');
        }
        $battery = count(array_filter($rows, fn (array $row): bool => (bool) $row['Battery']));
        return $battery > 0
            ? $this->T('Manage devices – %d devices, %d of them battery', count($rows), $battery)
            : $this->T('Manage devices – %d devices', count($rows));
    }

    private function HistoryTitle(): string
    {
        $n = count($this->HistoryRows());
        return $n === 1 ? $this->T('Update history – 1 entry') : $this->T('Update history – %d entries', $n);
    }

    private function NotifyTitle(): string
    {
        $visu = $this->ReadPropertyInteger('NotifyVisu');
        if ($visu < 10000) {
            return $this->T('Push message – off');
        }
        return IPS_InstanceExists($visu) ? $this->T('Push message – on (%s)', IPS_GetName($visu)) : $this->T('Push message – on');
    }

    private function SettingsSummary(): string
    {
        $hours = max(0, $this->ReadPropertyInteger('CheckInterval'));
        return $hours === 0 ? $this->T('no automatic check') : ($hours === 24 ? $this->T('daily') : $this->T('every %d hours', $hours));
    }

    private function FillForm(array &$items, array $fill): void
    {
        foreach ($items as &$item) {
            if (isset($item['name'], $fill[$item['name']])) {
                foreach ($fill[$item['name']] as $key => $value) {
                    $item[$key] = $value;
                }
            }
            if (isset($item['items']) && is_array($item['items'])) {
                $this->FillForm($item['items'], $fill);
            }
        }
    }

    private function SetValueIfChanged(string $ident, $value): void
    {
        $id = @$this->GetIDForIdent($ident);
        if (!$id) {
            return;
        }
        if ($this->GetValue($ident) !== $value || IPS_GetVariable($id)['VariableUpdated'] === 0) {
            $this->SetValue($ident, $value);
        }
    }

    private function SetStatusIfChanged(int $status): void
    {
        if ($this->GetStatus() !== $status) {
            $this->SetStatus($status);
        }
    }
}
