# Sonoff TH10 Client-Server Thermostat

A MicroPython-based client-server thermostat for the Sonoff TH10 with DS18B20 temperature sensor.

## Hardware Requirements

- Sonoff TH10
- DS18B20 temperature sensor (with Sonoff 2.5mm jack adapter)
- USB-TTL adapter (3.3V, e.g., CP2102, CH340, FTDI)

## Wiring for Flashing

Connect the USB-TTL adapter to the Sonoff TH10 header:

| USB-TTL | Sonoff |
|---------|--------|
| 3.3V    | VCC    |
| GND     | GND    |
| TX      | RX     |
| RX      | TX     |

**Important:** Use 3.3V, not 5V. Do not connect to mains power while the serial adapter is connected.

## Flashing MicroPython

### 1. Install tools

```bash
sudo apt install esptool
pip install mpremote
```

### 2. Download MicroPython firmware

Download the 1MB flash version from: https://micropython.org/download/ESP8266_GENERIC/

```bash
curl -LO https://micropython.org/resources/firmware/ESP8266_GENERIC-FLASH_1M-20251209-v1.27.0.bin
```

### 3. Put Sonoff in flash mode

1. Disconnect power
2. Hold down the button on the Sonoff
3. Connect power (plug in USB-TTL adapter)
4. Release the button after 2-3 seconds

### 4. Erase and flash

```bash
esptool --port /dev/ttyUSB0 erase_flash

esptool --port /dev/ttyUSB0 --baud 115200 write_flash --flash_size=detect 0 ESP8266_GENERIC-FLASH_1M-20251209-v1.27.0.bin
```

### 5. Verify

Power cycle the Sonoff, then connect:

```bash
screen /dev/ttyUSB0 115200
```

Press Enter to see the MicroPython REPL (`>>>`). Exit with `Ctrl+A` then `K`, then `Y`.

## Uploading Application Files

### 1. Configure WiFi and server

Edit `config.json` with your settings:

```json
{
    "wifi_ssid": "YOUR_WIFI_SSID",
    "wifi_password": "YOUR_WIFI_PASSWORD",
    "server_url": "http://your-server.com/th10/",
    "poll_interval_seconds": 60
}
```

### 2. Upload files

```bash
mpremote connect /dev/ttyUSB0 cp config.json :config.json
mpremote connect /dev/ttyUSB0 cp main.py :main.py
```

### 3. Reset the Sonoff

Unplug and replug power, or press the button. The LED will blink while connecting to WiFi.

## Updating Configuration

To update just the configuration (e.g., change WiFi or server URL):

```bash
mpremote connect /dev/ttyUSB0 cp config.json :config.json
```

Then reset the Sonoff.

## Server Setup

Deploy `server.php` to a PHP-enabled web server. The script will create a `data/` subdirectory for:

- `thermostat_data.json` - Device state and settings
- `thermostat.log` - Request log

### Protecting the Data Directory

Create `data/.htaccess` to prevent direct web access to log and data files:

```apache
# Deny all access to this directory
Order deny,allow
Deny from all

# Alternative syntax for Apache 2.4+
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
```

### Adjusting Temperature Thresholds

Edit `data/thermostat_data.json` on the server:

```json
{
    "aa:bb:cc:dd:ee:ff": {
        "temp_low": 18.0,
        "temp_high": 21.0
    }
}
```

### Manual Override

Set `manual_override` to force relay state:

```json
{
    "aa:bb:cc:dd:ee:ff": {
        "manual_override": true
    }
}
```

Remove the `manual_override` key to return to automatic mode.

## Troubleshooting

### Cannot connect during flashing

- Check TX/RX are crossed (not straight-through)
- Ensure you're using 3.3V
- Try entering flash mode again (hold button, reconnect power)

### No temperature reading

- Check sensor is plugged into the 2.5mm jack
- Verify sensor type (this code is for DS18B20, not AM2301)

### WiFi won't connect

- Verify SSID and password in config.json
- Ensure WiFi is 2.4GHz (ESP8266 doesn't support 5GHz)
