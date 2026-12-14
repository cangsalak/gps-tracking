#pragma once

// Initial defaults (stored & editable on-screen via ESP32 NVS Preferences)
#define DEFAULT_SERVER_URL "https://attc.rta.mi.th/tracking/api/v1/esp32/ingest.php"

// Touch Controller Pins (ESP32-2432S028R CYD uses VSPI for XPT2046)
#define TOUCH_CS_PIN   33
#define TOUCH_IRQ_PIN  36
#define TOUCH_MOSI_PIN 32
#define TOUCH_MISO_PIN 39
#define TOUCH_CLK_PIN  25

// Touch Calibration bounds (adjust if touch coordinates are inverted)
#define TS_MINX 300
#define TS_MAXX 3800
#define TS_MINY 300
#define TS_MAXY 3800

// GPS Module UART (NEO-6M / NEO-M8N)
// On ESP32-2432S028R, CN1 / P3 exposes GPIO 22 & GPIO 27 (or use GPIO 16/17 on DevKit)
#define GPS_RX_PIN 22
#define GPS_TX_PIN 27
#define GPS_BAUD   9600

// Optional Physical SOS Button (in addition to on-screen SOS button)
#define SOS_BUTTON_PIN 0
#define SOS_HOLD_MS    1500

// Intervals (milliseconds)
#define GPS_SEND_INTERVAL_MS  5000
#define HEARTBEAT_INTERVAL_MS 10000
#define OFFLINE_QUEUE_MAX     50
