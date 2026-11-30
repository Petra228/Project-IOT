# Hardware & Firmware Contract — AeroMonitor

> **Owns:** device hardware, wiring, firmware behaviour, the ThingSpeak field contract, the TalkBack command contract, and the ThingSpeak message budget. The web app's interpretation of these values (thresholds, Gas Index, offline rules) is owned by `prd.md` §5.

## 1. Bill of Materials (per monitor unit)

| Part | Notes |
|---|---|
| ESP32 DevKit (ESP32-WROOM-32) | Wi-Fi, 12-bit ADC. Only **ADC1** pins are usable for analog reads while Wi-Fi is on. |
| DHT11 | Temperature + humidity. Module boards usually include the 10 kΩ pull-up. |
| MQ-135 module (AO/DO, onboard load resistor) | Metal-oxide gas sensor. Heater **requires 5 V** (~150–180 mA). |
| 2 x 10 kΩ resistors | 1:2 voltage divider between MQ-135 `AO` and the ESP32 ADC pin. |
| 5 V supply, >= 1 A | USB 5 V is fine; do not power the MQ-135 from the 3V3 pin. |

## 2. Sensor Facts That Shape the Software

- **DHT11:** `0–50 °C` (`±2 °C`), `20–90 %RH` (`±5 %`), `1 °C` / `1 %` resolution, at most one read every `2 s`. The app therefore displays whole numbers; decimals would be false precision.
- **MQ-135:** responds to NH₃, NOx, benzene, alcohol, smoke and CO₂ at once (cross-sensitive). Its output is a voltage that rises as gas concentration rises (sensor resistance `Rs` falls). It does **not** output ppm. Converting to ppm would need a single target gas, the datasheet curve, a clean-air `R0`, and temperature/humidity compensation, which is out of scope for v1.
- **Burn-in and warm-up:** a new MQ-135 needs `24–48 h` of continuous power before readings stabilise, and a few minutes of heater warm-up after every power-on. The app ignores gas values while `uptime < warm-up` (`prd.md` §5.3).
- **Drift:** MOS sensors drift with age, temperature and humidity, so the app treats its clean-air baseline as something to re-capture periodically.

Consequence: firmware reports the **raw sensor voltage in mV**, and the app derives a **relative Gas Index** from a per-device clean-air baseline (`prd.md` §5.3).

## 3. Wiring

| Signal | ESP32 pin | Notes |
|---|---|---|
| DHT11 `DATA` | `GPIO4` | Digital; `VCC` to `3V3`. |
| MQ-135 `VCC` | `5V` / `VIN` | Heater needs 5 V. |
| MQ-135 `GND` | `GND` | Common ground with the ESP32. |
| MQ-135 `AO` | `GPIO34` (ADC1_CH6) via divider | `AO` - 10 kΩ - `GPIO34` - 10 kΩ - `GND`. Max pin voltage is 2.5 V, inside the ESP32's accurate ADC range at 11 dB attenuation. |

- **Never use ADC2 pins (`GPIO0, 2, 4, 12–15, 25–27`) for analog input**: ADC2 is unavailable while Wi-Fi is active. Valid ADC1 choices: `GPIO32–39`.
- Read with `analogSetPinAttenuation(34, ADC_11db)` and `analogReadMilliVolts(34)` (factory-calibrated), not raw `analogRead()`.

## 4. Diagnosing the Current Low Reading (`~200–300`)

If that number comes from `analogRead()`, it is about `0.16–0.24 V` at the pin. Check in this order:

1. **Heater supply.** Measure `VCC` on the module: it must be ~5 V. Powered from 3V3 the heater runs cold, `Rs` stays high, and `AO` stays low.
2. **Pin choice.** Move `AO` to an ADC1 pin (`GPIO34`) if it is on an ADC2 pin.
3. **Response test.** Breathe on the sensor or hold an alcohol swab near it. A working, warm sensor rises sharply within seconds and falls back over a minute. No response means wiring or heater fault.
4. **Burn-in.** Leave it powered for 24 h, then re-check the clean-air level.

Low output in clean air is normal for MQ-135; the response test is what proves it works.

## 5. Firmware Loop

1. Boot: load `publish_interval` from NVS (`Preferences`, default `60 s`), connect Wi-Fi.
2. Every `publish_interval` seconds:
   - Read DHT11 (retry once on `NaN`; on failure leave `field1`/`field2` empty).
   - Read MQ-135: average 32 samples of `analogReadMilliVolts()`, multiply by the divider factor (`2`) to report sensor-side mV.
   - Unless paused (`standby`), `POST` one ThingSpeak update with `field1–field5` (§6).
   - Fetch one TalkBack command (`commands/execute.json`) and apply it (§7). While paused, continue polling TalkBack so `RESUME` can be received without resetting the unit.
3. Clamp any interval to `20–3600 s` and persist it to NVS so it survives restarts.

ThingSpeak assigns the timestamp server-side, so the ESP32 needs no NTP sync.

## 6. ThingSpeak Channel Contract (one channel per device)

| Field | Meaning | Unit / Range |
|---|---|---|
| `field1` | Temperature (DHT11) | `°C`, integer, may be empty |
| `field2` | Relative humidity (DHT11) | `%`, integer, may be empty |
| `field3` | MQ-135 `AO` voltage (sensor side) | `mV`, `0–5000` |
| `field4` | Publish interval currently in effect | seconds, `20–3600` |
| `field5` | Uptime since boot | seconds |

`field4` and `field5` let the app confirm TalkBack commands (§7) and detect warm-up.

### Message Budget (ThingSpeak free tier)

- One update per channel every `15 s` at most; firmware enforces `>= 20 s` for margin.
- About `3,000,000` messages/year per account, roughly **`8,200` messages/day** across all channels, and **4 channels** max.
- Usage per day = sum over devices of `86400 / publish_interval`.

| Devices | Interval | Messages/day | Fits free tier |
|---|---|---|---|
| 1 | 20 s | 4,320 | Yes |
| 2 | 30 s | 5,760 | Yes |
| 3 | 30 s | 8,640 | **No** |
| 4 | 60 s | 5,760 | Yes |

Default `60 s` keeps up to 4 devices within budget. Check the account's usage page during week 1 to confirm whether TalkBack fetches also count against your plan; if they do, halve the device count or double the interval.

## 7. TalkBack Command Contract

| Command | Firmware action | App confirms when |
|---|---|---|
| `RESTART` | Call `ESP.restart()` after the command is fetched. | A reading arrives after `queued_at` whose `field5` (uptime) is smaller than the seconds elapsed since `queued_at`. |
| `INTERVAL_<n>` (`n` = `20–3600`) | Set and persist `publish_interval = n`. | A reading arrives after `queued_at` with `field4 == n`. |
| `PAUSE` | Enter software standby: skip ThingSpeak `POST` updates while keeping Wi-Fi/TalkBack polling active. | No new reading arrives later than `publish_interval + 30 s` after `queued_at` once `max(2 * publish_interval, 120 s)` has elapsed. |
| `RESUME` | Exit standby and resume ThingSpeak `POST` updates (`field1–field5`). | A new reading arrives with `recorded_at > queued_at`. |

- Unknown commands are ignored.
- Commands not confirmed within the expiry window (`prd.md` §5.5) are marked `expired` in the app.
- No `RECONNECT` command: an offline device cannot fetch TalkBack commands.

## 8. Hardware Bring-Up Checklist

- [ ] H1: MQ-135 heater on 5 V; `AO` on `GPIO34` through the 1:2 divider; DHT11 on `GPIO4`.
- [ ] H2: Serial monitor shows plausible temperature/humidity and a gas voltage that reacts to the breath/alcohol test.
- [ ] H3: 24 h burn-in completed.
- [ ] H4: Firmware publishes `field1–field5` to ThingSpeak at the configured interval.
- [ ] H5: `RESTART` and `INTERVAL_<n>` queued from the ThingSpeak web UI are applied by the device.
- [ ] H6: Clean-air baseline captured from the web app (`prd.md` FR-4.4).
