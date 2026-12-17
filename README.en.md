# ShellyFWCheck

🇩🇪 [Deutsche Anleitung](README.md)

Firmware overview and updates for Shelly devices in Symcon: **one instance shows the installed and the available firmware of all your Shellys** and starts updates at the push of a button – for a single device, a selection or all of them. Everything runs locally via the devices themselves, without the Shelly app and without a cloud account.

Current version: 1.0 (Build 45)

**Checking changes nothing. Updates only start when you press a button and confirm, never on their own.**

## Requirements

- Symcon version 8.0 or newer
- Shelly devices of **Gen2** or newer (Plus, Pro, Mini, Gen3, Gen4). Gen1 devices are recognised but not supported.
- Symcon must be able to reach the devices by IP, and the devices need internet access themselves (they download the firmware directly from the manufacturer).

## Installation

- **Module Store:** search for "Shelly Firmware Check" and install it.
- **or Module Control:** Add → `https://github.com/peterchrisben/ShellyFWCheck`

## Setup

1. Add an instance → **Shelly Firmware-Check**.
2. If the devices are password protected: enter the **master password** under **Password**.
3. Expand **Manage devices** and press **Search devices on the network** there – Shellys that were found appear marked blue in the list below. Devices that are not found (other network/VLAN) can be added there with "Add" and their IP address.
4. **Apply changes**. Shortly afterwards the name, model, installed and available version are shown in the **Overview** below.

As long as no device is entered, Symcon shows "Instance is inactive" – that is normal.

**How the module searches:** it uses the network search (mDNS) and also asks Symcon's **own network** address by address (e.g. `192.168.1.1` to `192.168.1.254`). This also finds Shellys that do not announce themselves in the network search – this affects e.g. some Plus 2PM. It takes a few seconds. If a device reported by the network search does not answer right away (weak Wi-Fi), the module asks again with more patience.

**Shellys in a different network** (guest or IoT network, garden shed): the search only finds devices in the network of Symcon. Under "Manage devices" you can enter additional address ranges at "Search further address ranges", e.g. From `192.168.20.1`, To `192.168.20.254`. If "To" is left empty, the whole network of the address is searched; the short form `192.168.20.0/24` works as well. At most 1024 addresses per row. Symcon must be able to reach the other network. Searching only happens with the button "Search devices on the network".

**Battery devices** (e.g. Shelly H&T): tick "Battery" in the device list. The device is then shown as "Sleeping" instead of as an error and is not counted under "Not reachable". Battery devices are only awake for about two seconds. In that time the module asks them for an update (the H&T answers in less than a second). While a device is asleep, an update is also derived from devices of the same model: if another H&T already runs a newer version, it is shown as available.

**Wake signal:** so that the module catches the right moment, select a variable in the column "Wake signal" that is written whenever the device wakes up – e.g. the temperature from the Shelly module (MQTT). When it is updated, the module queries only this device right away.

**Update for a sleeping device:** tick it and press "Update" below the list (or "Start all updates" above). The update is **scheduled** and starts by itself when the device next wakes up – even if the module does not yet know whether there is an update: when the device wakes up it asks for an update and starts one that exists right away – this also works for a device just added by hand that has never been awake ("Start all updates" only includes devices with a known update); it is confirmed on the wake-up after that. Without a wake signal this only works if the device happens to be awake during a check. Scheduled devices are shown in blue with their tick set in the overview. **Cancel:** remove the tick – the scheduled update is cancelled right away, "Apply changes" is not needed for this. Removing the tick "Battery" in the device list also discards the scheduled update.

**Tip for several devices:** first schedule all of them, then – if you do not want to wait – wake the devices one after another by button, ideally a few seconds apart. If several devices wake up shortly after each other, the module handles them in turn. Only during the big check of all devices ("Check now" or the automatic check, takes about half a minute) a device can be missed; it then stays scheduled and is handled when it next wakes up.

If a device has a different password: under "Manage devices" tick **Own PW** in its row and enter the password there. The user name is always "admin" on Shelly devices.

**Names – dialog "Name & instance":** a click on the name of a device in the overview opens the dialog for this device; ticking several devices and pressing **"Name & instance …"** (first row of buttons) works through them one after another ("Device 2 of 5"). In the dialog:
- **Name** – one field for the name, pre-filled with the name in the Shelly (or the name only in the module, or a scheduled name).
- Below it a line says what happens to the name, with two switches:
  - **Rename the Shelly** – **off** by default: the name only applies in this module, the Shelly stays as it is (so nobody overwrites names in the device by accident). **On:** the name is saved in the device and is then the same in the Shelly app and everywhere else – that is the best way. For sleeping battery devices it is **scheduled** and saved when the device next wakes up (overview: blue row, "name "…" scheduled"; afterwards green "name changed (time)").
  - **Rename the Symcon instance** – the linked instance gets the same name. Only visible if an instance is linked.
- **Link Symcon instance** (expand) – select the device's instance in Symcon (e.g. from a Shelly module), When an instance is linked, the section is called **"Linked to …"** and the dialog itself shows the button **Open "…"**, which jumps to the instance. **"Take over the name of the instance"** puts its name into the field above; with "Rename the Shelly" it then goes into the device. Linking alone does not change any name. The overview shows the linked instance in the **"Instance"** column; a click on it sets the button **"Open linked instance"** below the list to that instance – the button then jumps straight to it. Otherwise the module only reads the instance and registers it as a reference.

**"Done" messages:** "Updated (from …)" and "name changed" stay in the overview **permanently** by default (until the next update of the device). If you do not want that, set under "Check and display": **Show "done" messages for** 1 hour / 1 day / 1 week / permanently – after that time they disappear by themselves. To clear them right away: **"Clear "done""** below the list (ticked devices) or **"Clear all "done" messages"** above the overview. The update history keeps everything.

Emptying the field and applying discards a module-only name or a scheduled name – the name from the Shelly applies again. Names that are only set in the Shelly app are stored in the cloud and are not visible to the module.

Order of display: name only in the module before name in the Shelly. Name only in the module and the link apply at once (no "Apply changes" needed) and are tied to the device ID – they are kept when the IP address changes. After the last device the form reloads and shows a short summary at the top. By script: `SFW_AlignNames($id, '[]', 'device')` (names into the Shellys) or `'instance'` (rename linked instances).

## Operation

Above the overview are the buttons for all devices, below the list those for the ticked ones ("For the ticked devices: …"). The search sits in the section "Manage devices", the test message in the section "Push message". When collapsed, the section titles show the current state, e.g. "Manage devices – 19 devices, 4 of them battery".

| Button | What happens |
|---|---|
| Check now | queries all active devices |
| Start all updates | starts all available updates one after another, with a pause in between (default 20 seconds) |
| Update (below the list) | starts the updates for all devices ticked in the "Select" column of the overview (only devices with an available update are started) |
| Search devices on the network (in "Manage devices") | searches for Shellys via mDNS, in the own network and in the further address ranges; new devices and changed IP addresses are entered in the list below (effective after "Apply changes") |

After an update has been started, the module asks every minute until the device reports the new version ("Updated"). Some updates run in several steps inside the device: after the first trigger the device restarts but still reports the old version. The module recognises this intermediate step and triggers the update again by itself after about a minute (status "Step 2"). If the version stays unchanged for 15 minutes, the device is released again ("Update available – not confirmed …") and can be started once more. If the device completes the update by itself later, the next check shows "Up to date".

A click on the **IP address** in the overview opens the web interface of the device in a new window.

The column **Password** shows whether the web interface of the device is protected by a password ("yes" / "none") – so unprotected devices stand out at once; the header line shows the number ("3 without password"). The password is set in the web interface of the Shelly under Settings → Authentication. The column stays empty as long as the device has never answered.

**About the password in the module:** like every module setting it is stored in the configuration of Symcon (the password field only hides it) – so the Symcon server and its backups should be protected. It is never transmitted in plain text: the module logs in with digest authentication (SHA-256). It does not write the password to the debug output or the log.

The column **Auto update** shows whether automatic updating is switched on in the device itself (Off / Stable / Beta). This is a schedule inside the device; if it is on, the device updates itself, independently of this module.

To change it: tick the devices and press **Auto update off** or **Auto update stable** (daily at midnight) below the list. The module removes all existing update schedules of the device (including disabled leftovers) and, for "Stable", creates exactly one new schedule with the same structure the Shelly web interface uses. Other schedules (e.g. switching times) are not touched. Beta can only be switched on by script.

**Follow-up updates:** if a device offers the next update after an update started by the module (e.g. 2.0.0 → 2.0.3 → 2.2.0), the module continues by itself until the latest version is installed (at most five follow-up updates). Some devices only offer the next update a few minutes after restarting – so after every update the module keeps looking every minute for 15 minutes. Can be switched off under "Updates". Updates that have not been started at all ("Update available") are never started by the module on its own – use "Update" (below the list) or "Start all updates".

**Push message:** in the section "Push message" (the last section of the settings) you can select a tile visualization. When a check finds a new update, it receives a message ("Update available: name (version)"), only once per update. Without a selection there is no message. "Send test message" right next to it lets you try it out (it goes to the saved visualization).

**Update history:** at the very bottom of the form you find the last 50 version changes with time, device, old and new version and what triggered them (module, follow-up update or "not via the module" for auto update, web interface, app or Shelly itself). The installed version of the module is shown at the very bottom of the form.

**Control from the visualization:** with the tick "Enable control from the visualization" under "Updates" the module creates the variable "Command" (Check now / Start all updates). Without it the variable does not exist. Note: "Start all updates" runs from the visualization without confirmation.

Status in the overview: Up to date · Update available (yellow) · Update running or scheduled (blue) · Updated (green) · Not reachable / Password missing / Wrong password / Error (red) · Sleeping (battery devices, no colour).

## Variables

| Variable | Content |
|---|---|
| Updates available | number of devices with an update – e.g. as a trigger for a notification |
| Devices | number of active devices |
| Not reachable | number of devices that did not answer the last check (a device that does not answer the first time is asked again with more patience) |
| Devices with update | names of the devices with an update, comma separated |
| Last check | time of the last check |
| Overview | table of all devices for the visualization (can be switched off) |
| Command | only when enabled: Check now / Start all updates |

Variables keep the name of the language in which the instance was created.

## Script commands

```php
SFW_CheckAll($id);                      // check all devices
SFW_UpdateDevice($id, '192.168.1.50');  // start the update for one device
SFW_UpdateSelected($id, '["192.168.1.50","192.168.1.51"]'); // start updates for several devices one after another
SFW_UpdateAll($id);                     // start all available updates one after another, returns the number
SFW_Discover($id);                      // device search (only fills the open form)
SFW_SetAutoUpdate($id, '["192.168.1.50"]', 'stable'); // auto update in the device: 'off', 'stable' or 'beta'
SFW_AlignNames($id, '[]', 'device');   // align names: 'device' = into the Shellys, 'instance' = rename linked instances ('[]' = all)
SFW_GetDevices($id);                    // state of all devices as JSON (name = shown name, deviceName = name in the device, instance = linked instance, password = web interface protected by a password, namePending = scheduled name)
SFW_GetHistory($id);                    // update history as JSON (newest first); by: module, chain (follow-up update), external (not via the module)
```

## Notes

- During an update the device restarts; whether a relay keeps its state depends on the setting in the device.
- Only stable firmware is offered, no beta versions.
- Like all settings, the passwords are stored in the Symcon configuration.

## License

CC BY-NC-SA 4.0 – Peter Chrisben

Shelly is a trademark of its respective owner. ShellyFWCheck is a private project and is not affiliated with the manufacturer.
