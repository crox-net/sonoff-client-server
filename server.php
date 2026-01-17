<?php
/**
 * Sonoff TH10 Thermostat Server
 *
 * Usage: php -S 0.0.0.0:8080 server.php
 */

// Configuration
$DATA_DIR = __DIR__ . '/data';
$DATA_FILE = $DATA_DIR . '/thermostat_data.json';
$LOG_FILE = $DATA_DIR . '/thermostat.log';

// Create data directory if it doesn't exist
if (!is_dir($DATA_DIR)) {
    mkdir($DATA_DIR, 0755, true);
}

// Temperature thresholds (set relay_on = true when temp < LOW, false when temp > HIGH)
$TEMP_LOW = 20.0;   // Turn ON below this
$TEMP_HIGH = 22.0;  // Turn OFF above this

/**
 * Log message to file only
 */
function logMessage($message) {
    global $LOG_FILE;
    $timestamp = date('Y-m-d H:i:s');
    $line = "[$timestamp] $message\n";
    file_put_contents($LOG_FILE, $line, FILE_APPEND);
}

/**
 * Load stored data for all devices
 */
function loadData() {
    global $DATA_FILE;
    if (file_exists($DATA_FILE)) {
        return json_decode(file_get_contents($DATA_FILE), true) ?: [];
    }
    return [];
}

/**
 * Save data for all devices
 */
function saveData($data) {
    global $DATA_FILE;
    file_put_contents($DATA_FILE, json_encode($data, JSON_PRETTY_PRINT));
}

/**
 * Determine desired relay state based on temperature (thermostat logic)
 */
function calculateRelayState($currentRelayState, $temperature, $device) {
    global $TEMP_LOW, $TEMP_HIGH;

    // Use device-specific thresholds if set, otherwise use defaults
    $tempLow = $device['temp_low'] ?? $TEMP_LOW;
    $tempHigh = $device['temp_high'] ?? $TEMP_HIGH;

    // Manual override check
    if (isset($device['manual_override'])) {
        return $device['manual_override'];
    }

    // Hysteresis-based thermostat logic
    if ($temperature === null) {
        // No temperature reading, keep current state
        return $currentRelayState;
    }

    if ($temperature < $tempLow) {
        return true;  // Too cold, turn on
    } elseif ($temperature > $tempHigh) {
        return false; // Too hot, turn off
    }

    // In the middle, keep current state (hysteresis)
    return $currentRelayState;
}

/**
 * Handle the API request
 */
function handleRequest() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    // Parse JSON body
    $input = file_get_contents('php://input');
    $payload = json_decode($input, true);

    if (!$payload) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON']);
        return;
    }

    // Extract fields
    $macAddress = $payload['mac_address'] ?? null;
    $relayOn = $payload['relay_on'] ?? false;
    $temperature = $payload['temperature'] ?? null;

    if (!$macAddress) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing mac_address']);
        return;
    }

    logMessage("Received from $macAddress: relay=" . ($relayOn ? 'ON' : 'OFF') . ", temp=" . ($temperature ?? 'N/A') . "C");

    // Load existing data
    $data = loadData();

    // Get or create device entry
    if (!isset($data[$macAddress])) {
        $data[$macAddress] = [
            'first_seen' => date('Y-m-d H:i:s'),
            'temp_low' => 20.0,
            'temp_high' => 22.0,
        ];
    }

    // Update device data
    $data[$macAddress]['last_seen'] = date('Y-m-d H:i:s');
    $data[$macAddress]['last_temperature'] = $temperature;
    $data[$macAddress]['last_relay_state'] = $relayOn;

    // Calculate desired relay state
    $desiredState = calculateRelayState($relayOn, $temperature, $data[$macAddress]);

    // Save updated data
    saveData($data);

    logMessage("Response to $macAddress: relay=" . ($desiredState ? 'ON' : 'OFF'));

    // Return response
    header('Content-Type: application/json');
    echo json_encode([
        'relay_on' => $desiredState
    ]);
}

// Run
handleRequest();
