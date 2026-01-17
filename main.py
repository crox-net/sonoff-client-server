import machine
import network
import onewire
import ds18x20
import time
import json
import urequests

# Sonoff TH10 pin definitions
RELAY_PIN = 12
LED_PIN = 13
SENSOR_PIN = 14

# Initialize hardware
relay = machine.Pin(RELAY_PIN, machine.Pin.OUT)
led = machine.Pin(LED_PIN, machine.Pin.OUT)
sensor_pin = machine.Pin(SENSOR_PIN)
ow = onewire.OneWire(sensor_pin)
ds = ds18x20.DS18X20(ow)

# WiFi interface
wlan = network.WLAN(network.STA_IF)


def load_config():
    """Load configuration from config.json"""
    with open('config.json', 'r') as f:
        return json.load(f)


def led_on():
    led.value(0)  # Active low


def led_off():
    led.value(1)


def set_relay(state):
    """Set relay state (True = on, False = off)"""
    relay.value(1 if state else 0)


def get_relay_state():
    """Get current relay state"""
    return relay.value() == 1


def get_mac_address():
    """Get MAC address as string"""
    mac = wlan.config('mac')
    return ':'.join('{:02x}'.format(b) for b in mac)


def connect_wifi(ssid, password):
    """Connect to WiFi, retry forever on failure"""
    wlan.active(True)

    if wlan.isconnected():
        return True

    print('Connecting to WiFi: {}'.format(ssid))
    wlan.connect(ssid, password)

    # Wait for connection with timeout
    max_wait = 20
    while max_wait > 0:
        if wlan.isconnected():
            print('WiFi connected. IP:', wlan.ifconfig()[0])
            return True
        led.value(not led.value())  # Blink LED while connecting
        time.sleep(0.5)
        max_wait -= 1

    print('WiFi connection failed')
    led_off()
    return False


def read_temperature():
    """Read temperature from DS18B20 sensor"""
    try:
        roms = ds.scan()
        if not roms:
            print('No temperature sensor found')
            return None

        ds.convert_temp()
        time.sleep_ms(750)
        temp = ds.read_temp(roms[0])
        return round(temp, 2)
    except Exception as e:
        print('Temperature read error:', e)
        return None


def post_status(url, mac, relay_state, temperature):
    """POST status to server and return desired relay state"""
    payload = {
        'mac_address': mac,
        'relay_on': relay_state,
        'temperature': temperature
    }

    try:
        print('Posting to:', url)
        print('Payload:', payload)

        response = urequests.post(
            url,
            json=payload,
            headers={'Content-Type': 'application/json'}
        )

        if response.status_code == 200:
            data = response.json()
            response.close()
            print('Response:', data)
            return data.get('relay_on', relay_state)
        else:
            print('HTTP error:', response.status_code)
            response.close()
            return None
    except Exception as e:
        print('Request error:', e)
        return None


def main():
    """Main loop"""
    config = load_config()

    ssid = config['wifi_ssid']
    password = config['wifi_password']
    url = config['server_url']
    interval = config['poll_interval_seconds']

    print('Sonoff TH10 starting...')
    print('Poll interval:', interval, 'seconds')

    # Initial LED off
    led_off()

    # Get MAC address
    wlan.active(True)
    mac = get_mac_address()
    print('MAC address:', mac)

    while True:
        # Ensure WiFi is connected
        while not wlan.isconnected():
            print('WiFi disconnected, reconnecting...')
            connect_wifi(ssid, password)
            if not wlan.isconnected():
                print('Retrying in 10 seconds...')
                time.sleep(10)

        # Read temperature
        temperature = read_temperature()

        # Get current relay state
        relay_state = get_relay_state()

        # Post status and get desired state
        led_on()
        desired_state = post_status(url, mac, relay_state, temperature)
        led_off()

        # Update relay if we got a valid response
        if desired_state is not None:
            if desired_state != relay_state:
                print('Changing relay:', 'ON' if desired_state else 'OFF')
                set_relay(desired_state)
        else:
            print('No valid response, keeping current state')

        # Wait for next poll
        print('Sleeping for', interval, 'seconds...')
        time.sleep(interval)


if __name__ == '__main__':
    main()
