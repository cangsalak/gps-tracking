#include <Arduino.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <WiFiClientSecure.h>
#include <Preferences.h>
#include <SPI.h>
#include <TFT_eSPI.h>
#include <XPT2046_Touchscreen.h>
#include <TinyGPSPlus.h>
#include <ArduinoJson.h>

#if __has_include("config.h")
#include "config.h"
#else
#include "config.example.h"
#endif

// ============================================================================
// Data Structures & Globals
// ============================================================================
struct DeviceConfig {
    String wifiSsid;
    String wifiPass;
    String serverUrl;
    String deviceToken;
    String personnelId;
};

struct GpsPoint {
    double lat;
    double lng;
    double speedMps;
    double courseDeg;
    double hdop;
    uint32_t seq;
    char recordedAt[24];
};

enum ScreenState {
    SCREEN_MAIN = 0,
    SCREEN_SETTINGS = 1,
    SCREEN_KEYBOARD = 2,
    SCREEN_WIFI_SCAN = 3
};

Preferences prefs;
DeviceConfig cfg;
TFT_eSPI tft = TFT_eSPI();
SPIClass touchSpi(VSPI);
XPT2046_Touchscreen ts(TOUCH_CS_PIN, TOUCH_IRQ_PIN);
TinyGPSPlus gps;
HardwareSerial GpsSerial(2);

ScreenState currentScreen = SCREEN_MAIN;
int editingFieldIndex = 0; // 0=SSID, 1=Pass, 2=URL, 3=Token, 4=PersonnelID
String kbBuffer = "";
bool kbShift = false;
bool kbSymbols = false;

String scannedSsids[8];
int scannedCount = 0;

GpsPoint offlineQueue[OFFLINE_QUEUE_MAX];
int queueCount = 0;
uint32_t seqCounter = 0;

unsigned long lastSendMs = 0;
unsigned long lastHeartbeatMs = 0;
unsigned long lastDisplayMs = 0;
unsigned long lastTouchMs = 0;
unsigned long sosPressStartMs = 0;
bool sosBannerActive = false;
bool lastSyncOk = false;

// ============================================================================
// NVS Storage (Preferences)
// ============================================================================
void loadConfig() {
    prefs.begin("gpstrack", true);
    cfg.wifiSsid    = prefs.getString("ssid", "");
    cfg.wifiPass    = prefs.getString("pass", "");
    cfg.serverUrl   = prefs.getString("url", DEFAULT_SERVER_URL);
    cfg.deviceToken = prefs.getString("token", "");
    cfg.personnelId = prefs.getString("pid", "");
    prefs.end();
}

void saveConfig() {
    prefs.begin("gpstrack", false);
    prefs.putString("ssid", cfg.wifiSsid);
    prefs.putString("pass", cfg.wifiPass);
    prefs.putString("url", cfg.serverUrl);
    prefs.putString("token", cfg.deviceToken);
    prefs.putString("pid", cfg.personnelId);
    prefs.end();
}

void connectWifiFromConfig() {
    WiFi.disconnect(true);
    if (cfg.wifiSsid.length() == 0) return;
    WiFi.mode(WIFI_STA);
    WiFi.begin(cfg.wifiSsid.c_str(), cfg.wifiPass.c_str());
}

// ============================================================================
// Queue & Network Sync
// ============================================================================
void enqueuePoint(const GpsPoint& pt) {
    if (queueCount >= OFFLINE_QUEUE_MAX) {
        for (int i = 1; i < OFFLINE_QUEUE_MAX; i++) {
            offlineQueue[i - 1] = offlineQueue[i];
        }
        queueCount = OFFLINE_QUEUE_MAX - 1;
    }
    offlineQueue[queueCount++] = pt;
}

bool postJsonToServer(const String& payload) {
    if (WiFi.status() != WL_CONNECTED || cfg.serverUrl.length() == 0) return false;

    HTTPClient http;
    WiFiClientSecure secureClient;
    WiFiClient plainClient;

    bool began = false;
    if (cfg.serverUrl.startsWith("https://")) {
        secureClient.setInsecure();
        began = http.begin(secureClient, cfg.serverUrl);
    } else {
        began = http.begin(plainClient, cfg.serverUrl);
    }
    if (!began) return false;

    http.setTimeout(8000);
    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-Device-Token", cfg.deviceToken);

    int code = http.POST(payload);
    http.end();
    return code >= 200 && code < 300;
}

void flushGpsQueue() {
    if (queueCount == 0 || WiFi.status() != WL_CONNECTED || cfg.personnelId.length() == 0) return;

    JsonDocument doc;
    doc["action"] = "sync";
    doc["personnel_id"] = cfg.personnelId;
    JsonArray arr = doc["records"].to<JsonArray>();

    int batchLimit = min(queueCount, 10);
    for (int i = 0; i < batchLimit; i++) {
        JsonObject obj = arr.add<JsonObject>();
        obj["sequence_no"] = offlineQueue[i].seq;
        obj["latitude"] = offlineQueue[i].lat;
        obj["longitude"] = offlineQueue[i].lng;
        obj["speed"] = offlineQueue[i].speedMps;
        obj["heading"] = offlineQueue[i].courseDeg;
        obj["accuracy"] = max(5.0, offlineQueue[i].hdop * 5.0);
        if (offlineQueue[i].recordedAt[0] != '\0') {
            obj["recorded_at"] = offlineQueue[i].recordedAt;
        }
    }

    String jsonStr;
    serializeJson(doc, jsonStr);
    if (postJsonToServer(jsonStr)) {
        lastSyncOk = true;
        for (int i = batchLimit; i < queueCount; i++) {
            offlineQueue[i - batchLimit] = offlineQueue[i];
        }
        queueCount -= batchLimit;
    } else {
        lastSyncOk = false;
    }
}

void sendHeartbeatOnly() {
    if (WiFi.status() != WL_CONNECTED || cfg.personnelId.length() == 0) return;
    JsonDocument doc;
    doc["action"] = "heartbeat";
    doc["personnel_id"] = cfg.personnelId;
    String jsonStr;
    serializeJson(doc, jsonStr);
    lastSyncOk = postJsonToServer(jsonStr);
}

void sendSosAlert() {
    JsonDocument doc;
    doc["action"] = "sos";
    doc["personnel_id"] = cfg.personnelId;
    doc["event_type"] = "SOS_EMERGENCY";
    doc["severity"] = "CRITICAL";
    doc["title"] = "แจ้งเหตุฉุกเฉิน SOS จากหน้าจอ ESP32";
    doc["description"] = "กำลังพลกดปุ่ม SOS บนหน้าจออุปกรณ์";
    if (gps.location.isValid()) {
        doc["latitude"] = gps.location.lat();
        doc["longitude"] = gps.location.lng();
    }
    String jsonStr;
    serializeJson(doc, jsonStr);
    if (postJsonToServer(jsonStr)) {
        sosBannerActive = true;
    }
}

// ============================================================================
// UI Drawing (320x240 Landscape)
// ============================================================================
void drawMainScreen() {
    tft.fillScreen(TFT_BLACK);

    // Top Status Bar
    tft.fillRect(0, 0, 320, 32, 0x10A2); // Dark slate
    tft.setTextColor(TFT_WHITE, 0x10A2);
    tft.setTextSize(2);
    tft.setCursor(8, 8);
    tft.print(cfg.personnelId.length() ? cfg.personnelId : "UNCONFIGURED");

    bool wifiOk = (WiFi.status() == WL_CONNECTED);
    uint16_t badgeColor = wifiOk ? TFT_DARKGREEN : TFT_RED;
    tft.fillRoundRect(225, 4, 88, 24, 6, badgeColor);
    tft.setTextSize(1);
    tft.setTextColor(TFT_WHITE, badgeColor);
    tft.setCursor(238, 12);
    tft.print(wifiOk ? "ONLINE" : "OFFLINE");

    // Telemetry Card
    tft.drawRoundRect(8, 40, 304, 130, 8, TFT_DARKGREY);
    tft.setTextSize(2);
    tft.setTextColor(TFT_CYAN, TFT_BLACK);
    tft.setCursor(18, 50);
    if (gps.location.isValid()) {
        tft.printf("LAT: %.6f", gps.location.lat());
        tft.setCursor(18, 76);
        tft.printf("LNG: %.6f", gps.location.lng());
        tft.setTextColor(TFT_YELLOW, TFT_BLACK);
        tft.setCursor(18, 106);
        tft.printf("SPD: %.1f km/h", gps.speed.isValid() ? gps.speed.kmph() : 0.0);
    } else {
        tft.setTextColor(TFT_ORANGE, TFT_BLACK);
        tft.print("GPS: Searching...");
        tft.setTextSize(1);
        tft.setCursor(18, 80);
        tft.setTextColor(TFT_LIGHTGREY, TFT_BLACK);
        tft.print("Waiting for satellite fix...");
    }

    tft.setTextSize(1);
    tft.setTextColor(TFT_LIGHTGREY, TFT_BLACK);
    tft.setCursor(18, 142);
    tft.printf("SAT: %d   QUEUE: %d   SYNC: %s",
        gps.satellites.isValid() ? gps.satellites.value() : 0,
        queueCount,
        lastSyncOk ? "OK" : "--"
    );

    if (sosBannerActive) {
        tft.fillRoundRect(180, 136, 124, 22, 4, TFT_RED);
        tft.setTextColor(TFT_WHITE, TFT_RED);
        tft.setCursor(192, 143);
        tft.print("SOS SENT!");
    }

    // Bottom Touch Buttons
    tft.fillRoundRect(8, 182, 148, 48, 8, TFT_RED);
    tft.setTextColor(TFT_WHITE, TFT_RED);
    tft.setTextSize(2);
    tft.setCursor(58, 198);
    tft.print("SOS");

    tft.fillRoundRect(164, 182, 148, 48, 8, 0x03EF); // Blue
    tft.setTextColor(TFT_WHITE, 0x03EF);
    tft.setCursor(190, 198);
    tft.print("SETUP");
}

String maskValue(const String& v, bool isSecret = false) {
    if (v.length() == 0) return "(not set)";
    if (isSecret) return "********";
    if (v.length() > 22) return v.substring(0, 19) + "...";
    return v;
}

void drawSettingsScreen() {
    tft.fillScreen(TFT_BLACK);
    tft.fillRect(0, 0, 320, 28, 0x10A2);
    tft.setTextColor(TFT_WHITE, 0x10A2);
    tft.setTextSize(2);
    tft.setCursor(8, 6);
    tft.print("DEVICE SETUP");

    const char* labels[5] = { "Wi-Fi:", "Pass:", "URL:", "Token:", "ID:" };
    String vals[5] = {
        maskValue(cfg.wifiSsid),
        maskValue(cfg.wifiPass, true),
        maskValue(cfg.serverUrl),
        maskValue(cfg.deviceToken, true),
        maskValue(cfg.personnelId)
    };

    for (int i = 0; i < 5; i++) {
        int y = 34 + i * 31;
        tft.fillRoundRect(8, y, 240, 27, 4, 0x18E3);
        tft.setTextSize(1);
        tft.setTextColor(TFT_CYAN, 0x18E3);
        tft.setCursor(14, y + 9);
        tft.print(labels[i]);
        tft.setTextColor(TFT_WHITE, 0x18E3);
        tft.setCursor(62, y + 9);
        tft.print(vals[i]);

        // Edit button
        tft.fillRoundRect(254, y, 58, 27, 4, 0x03EF);
        tft.setTextColor(TFT_WHITE, 0x03EF);
        tft.setCursor(268, y + 9);
        tft.print(i == 0 ? "SCAN" : "EDIT");
    }

    // Bottom buttons: SAVE & CONNECT | BACK
    tft.fillRoundRect(8, 196, 196, 36, 6, TFT_DARKGREEN);
    tft.setTextSize(2);
    tft.setTextColor(TFT_WHITE, TFT_DARKGREEN);
    tft.setCursor(22, 206);
    tft.print("SAVE & CONNECT");

    tft.fillRoundRect(212, 196, 100, 36, 6, TFT_DARKGREY);
    tft.setTextColor(TFT_WHITE, TFT_DARKGREY);
    tft.setCursor(236, 206);
    tft.print("BACK");
}

const char* kbRowsLower[3] = { "qwertyuiop", "asdfghjkl", "zxcvbnm-._" };
const char* kbRowsUpper[3] = { "QWERTYUIOP", "ASDFGHJKL", "ZXCVBNM-._" };
const char* kbRowsSym[3]   = { "1234567890", "!@#$%^&*()", "/:?=&+_~[]" };

void drawKeyboardScreen() {
    tft.fillScreen(TFT_BLACK);

    const char* titles[5] = { "Wi-Fi SSID", "Wi-Fi Password", "Server URL", "Device Token", "Personnel ID" };
    tft.setTextSize(1);
    tft.setTextColor(TFT_CYAN, TFT_BLACK);
    tft.setCursor(8, 4);
    tft.print(titles[editingFieldIndex]);

    // Input Box
    tft.fillRoundRect(8, 16, 304, 30, 4, 0x18E3);
    tft.drawRoundRect(8, 16, 304, 30, 4, TFT_WHITE);
    tft.setTextSize(1);
    tft.setTextColor(TFT_WHITE, 0x18E3);
    tft.setCursor(14, 27);
    String shown = kbBuffer.length() > 44 ? kbBuffer.substring(kbBuffer.length() - 44) : kbBuffer;
    tft.print(shown + "_");

    const char** rows = kbSymbols ? kbRowsSym : (kbShift ? kbRowsUpper : kbRowsLower);
    for (int r = 0; r < 3; r++) {
        int len = strlen(rows[r]);
        int keyW = 30;
        int startX = (320 - len * (keyW + 1)) / 2;
        int y = 54 + r * 38;
        for (int c = 0; c < len; c++) {
            int x = startX + c * (keyW + 1);
            tft.fillRoundRect(x, y, keyW, 34, 4, 0x2104);
            tft.setTextSize(2);
            tft.setTextColor(TFT_WHITE, 0x2104);
            tft.setCursor(x + 9, y + 9);
            tft.print(rows[r][c]);
        }
    }

    // Bottom Function Row (y = 172..232)
    tft.fillRoundRect(6, 174, 58, 56, 5, kbSymbols ? TFT_ORANGE : 0x3186);
    tft.setTextSize(1);
    tft.setTextColor(TFT_WHITE, kbSymbols ? TFT_ORANGE : 0x3186);
    tft.setCursor(14, 198);
    tft.print(kbSymbols ? "ABC" : "123/#");

    tft.fillRoundRect(68, 174, 54, 56, 5, kbShift ? TFT_BLUE : 0x3186);
    tft.setTextColor(TFT_WHITE, kbShift ? TFT_BLUE : 0x3186);
    tft.setCursor(80, 198);
    tft.print("SHIFT");

    tft.fillRoundRect(126, 174, 62, 56, 5, 0x3186);
    tft.setTextColor(TFT_WHITE, 0x3186);
    tft.setCursor(142, 198);
    tft.print("SPACE");

    tft.fillRoundRect(192, 174, 54, 56, 5, TFT_MAROON);
    tft.setTextColor(TFT_WHITE, TFT_MAROON);
    tft.setCursor(208, 198);
    tft.print("DEL");

    tft.fillRoundRect(250, 174, 64, 56, 5, TFT_DARKGREEN);
    tft.setTextColor(TFT_WHITE, TFT_DARKGREEN);
    tft.setCursor(272, 198);
    tft.print("OK");
}

void drawWifiScanScreen() {
    tft.fillScreen(TFT_BLACK);
    tft.fillRect(0, 0, 320, 28, 0x10A2);
    tft.setTextSize(2);
    tft.setTextColor(TFT_WHITE, 0x10A2);
    tft.setCursor(8, 6);
    tft.print("SELECT WI-FI");

    for (int i = 0; i < scannedCount && i < 5; i++) {
        int y = 34 + i * 31;
        tft.fillRoundRect(8, y, 304, 27, 4, 0x18E3);
        tft.setTextSize(1);
        tft.setTextColor(TFT_WHITE, 0x18E3);
        tft.setCursor(16, y + 9);
        tft.print(scannedSsids[i]);
    }

    tft.fillRoundRect(8, 196, 196, 36, 6, 0x03EF);
    tft.setTextSize(2);
    tft.setTextColor(TFT_WHITE, 0x03EF);
    tft.setCursor(28, 206);
    tft.print("TYPE MANUAL");

    tft.fillRoundRect(212, 196, 100, 36, 6, TFT_DARKGREY);
    tft.setTextColor(TFT_WHITE, TFT_DARKGREY);
    tft.setCursor(236, 206);
    tft.print("BACK");
}

// ============================================================================
// Touch Handling
// ============================================================================
bool readTouchXY(int& tx, int& ty) {
    if (!ts.tirqTouched() || !ts.touched()) return false;
    unsigned long now = millis();
    if (now - lastTouchMs < 220) return false;
    lastTouchMs = now;

    TS_Point p = ts.getPoint();
    tx = map(p.x, TS_MINX, TS_MAXX, 0, 320);
    ty = map(p.y, TS_MINY, TS_MAXY, 0, 240);
    tx = constrain(tx, 0, 319);
    ty = constrain(ty, 0, 239);
    return true;
}

void openKeyboardForField(int idx) {
    editingFieldIndex = idx;
    if (idx == 0) kbBuffer = cfg.wifiSsid;
    else if (idx == 1) kbBuffer = cfg.wifiPass;
    else if (idx == 2) kbBuffer = cfg.serverUrl;
    else if (idx == 3) kbBuffer = cfg.deviceToken;
    else kbBuffer = cfg.personnelId;
    currentScreen = SCREEN_KEYBOARD;
    drawKeyboardScreen();
}

void applyKeyboardBuffer() {
    if (editingFieldIndex == 0) cfg.wifiSsid = kbBuffer;
    else if (editingFieldIndex == 1) cfg.wifiPass = kbBuffer;
    else if (editingFieldIndex == 2) cfg.serverUrl = kbBuffer;
    else if (editingFieldIndex == 3) cfg.deviceToken = kbBuffer;
    else cfg.personnelId = kbBuffer;
}

void handleTouch(int tx, int ty) {
    if (currentScreen == SCREEN_MAIN) {
        if (ty >= 180) {
            if (tx < 160) {
                sendSosAlert();
                drawMainScreen();
            } else {
                currentScreen = SCREEN_SETTINGS;
                drawSettingsScreen();
            }
        }
        return;
    }

    if (currentScreen == SCREEN_SETTINGS) {
        if (ty >= 34 && ty < 189) {
            int row = (ty - 34) / 31;
            if (row >= 0 && row < 5) {
                if (row == 0 && tx >= 254) {
                    tft.fillScreen(TFT_BLACK);
                    tft.setTextSize(2);
                    tft.setTextColor(TFT_CYAN, TFT_BLACK);
                    tft.setCursor(40, 100);
                    tft.print("Scanning Wi-Fi...");
                    WiFi.mode(WIFI_STA);
                    int n = WiFi.scanNetworks();
                    scannedCount = min(n, 5);
                    for (int i = 0; i < scannedCount; i++) {
                        scannedSsids[i] = WiFi.SSID(i);
                    }
                    currentScreen = SCREEN_WIFI_SCAN;
                    drawWifiScanScreen();
                } else {
                    openKeyboardForField(row);
                }
            }
        } else if (ty >= 196) {
            if (tx < 208) {
                saveConfig();
                connectWifiFromConfig();
            }
            currentScreen = SCREEN_MAIN;
            drawMainScreen();
        }
        return;
    }

    if (currentScreen == SCREEN_WIFI_SCAN) {
        if (ty >= 34 && ty < 189) {
            int row = (ty - 34) / 31;
            if (row >= 0 && row < scannedCount) {
                cfg.wifiSsid = scannedSsids[row];
                currentScreen = SCREEN_SETTINGS;
                drawSettingsScreen();
            }
        } else if (ty >= 196) {
            if (tx < 208) {
                openKeyboardForField(0);
            } else {
                currentScreen = SCREEN_SETTINGS;
                drawSettingsScreen();
            }
        }
        return;
    }

    if (currentScreen == SCREEN_KEYBOARD) {
        if (ty >= 54 && ty < 168) {
            int r = (ty - 54) / 38;
            const char** rows = kbSymbols ? kbRowsSym : (kbShift ? kbRowsUpper : kbRowsLower);
            int len = strlen(rows[r]);
            int keyW = 30;
            int startX = (320 - len * (keyW + 1)) / 2;
            int c = (tx - startX) / (keyW + 1);
            if (c >= 0 && c < len) {
                kbBuffer += rows[r][c];
                drawKeyboardScreen();
            }
        } else if (ty >= 174) {
            if (tx < 64) {
                kbSymbols = !kbSymbols;
                drawKeyboardScreen();
            } else if (tx < 122) {
                kbShift = !kbShift;
                kbSymbols = false;
                drawKeyboardScreen();
            } else if (tx < 190) {
                kbBuffer += ' ';
                drawKeyboardScreen();
            } else if (tx < 248) {
                if (kbBuffer.length() > 0) kbBuffer.remove(kbBuffer.length() - 1);
                drawKeyboardScreen();
            } else {
                applyKeyboardBuffer();
                currentScreen = SCREEN_SETTINGS;
                drawSettingsScreen();
            }
        }
    }
}

// ============================================================================
// Setup & Loop
// ============================================================================
void setup() {
    Serial.begin(115200);
    pinMode(SOS_BUTTON_PIN, INPUT_PULLUP);

    tft.init();
    tft.setRotation(1); // Landscape 320x240
    pinMode(TFT_BL, OUTPUT);
    digitalWrite(TFT_BL, HIGH);

    touchSpi.begin(TOUCH_CLK_PIN, TOUCH_MISO_PIN, TOUCH_MOSI_PIN, TOUCH_CS_PIN);
    ts.begin(touchSpi);
    ts.setRotation(1);

    GpsSerial.begin(GPS_BAUD, SERIAL_8N1, GPS_RX_PIN, GPS_TX_PIN);
    loadConfig();

    if (cfg.wifiSsid.length() == 0 || cfg.personnelId.length() == 0) {
        currentScreen = SCREEN_SETTINGS;
        drawSettingsScreen();
    } else {
        connectWifiFromConfig();
        currentScreen = SCREEN_MAIN;
        drawMainScreen();
    }
}

void loop() {
    while (GpsSerial.available() > 0) {
        gps.encode(GpsSerial.read());
    }

    int tx = 0, ty = 0;
    if (readTouchXY(tx, ty)) {
        handleTouch(tx, ty);
    }

    unsigned long now = millis();

    // Optional physical SOS button
    if (digitalRead(SOS_BUTTON_PIN) == LOW) {
        if (sosPressStartMs == 0) sosPressStartMs = now;
        else if (!sosBannerActive && (now - sosPressStartMs >= SOS_HOLD_MS)) {
            sendSosAlert();
        }
    } else {
        sosPressStartMs = 0;
    }

    if (now - lastSendMs >= GPS_SEND_INTERVAL_MS) {
        lastSendMs = now;
        if (gps.location.isValid()) {
            GpsPoint pt{};
            pt.lat = gps.location.lat();
            pt.lng = gps.location.lng();
            pt.speedMps = gps.speed.isValid() ? gps.speed.mps() : 0.0;
            pt.courseDeg = gps.course.isValid() ? gps.course.deg() : 0.0;
            pt.hdop = gps.hdop.isValid() ? gps.hdop.hdop() : 2.0;
            pt.seq = ++seqCounter;
            if (gps.date.isValid() && gps.time.isValid() && gps.date.year() >= 2024) {
                snprintf(
                    pt.recordedAt, sizeof(pt.recordedAt),
                    "%04d-%02d-%02dT%02d:%02d:%02dZ",
                    gps.date.year(), gps.date.month(), gps.date.day(),
                    gps.time.hour(), gps.time.minute(), gps.time.second()
                );
            }
            enqueuePoint(pt);
            flushGpsQueue();
        }
    }

    if (now - lastHeartbeatMs >= HEARTBEAT_INTERVAL_MS) {
        lastHeartbeatMs = now;
        if (queueCount > 0) flushGpsQueue();
        else sendHeartbeatOnly();
    }

    if (currentScreen == SCREEN_MAIN && (now - lastDisplayMs >= 1000)) {
        lastDisplayMs = now;
        drawMainScreen();
    }
}
