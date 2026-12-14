#include <Arduino.h>
#include <WiFi.h>
#include <PubSubClient.h>
#include <ArduinoJson.h>
#include <DHT.h>

// --- Konfigurasi Wi-Fi & MQTT ---
const char* WIFI_SSID = "CHERRY"; // setel ini berdasarkan wifi yang lagi dipake
const char* WIFI_PASSWORD = "2122260315"; // ini juga

const char* MQTT_SERVER = "192.168.100.51"; // Ganti dengan IPv4 laptop tempat broker jalan
const int MQTT_PORT = 1883;
const char* MQTT_TOPIC = "vending/temp/telemetry";
const char* DEVICE_ID = "ESP32-vending-politeknik";

// --- Pin Sensor & LED ---
#define DHTPIN 15               // D15 (GPIO 15) - pin DATA DHT22
#define DHTTYPE DHT22

// D4 (GPIO 4) = LED Hijau, D5 (GPIO 5) = LED Merah
const int PIN_JALUR_MERAH = 5;
const int PIN_JALUR_HIJAU = 4;

const float BATAS_SUHU = 31.0;
const unsigned long INTERVAL_KIRIM_MS = 5000;

DHT dht(DHTPIN, DHTTYPE);
WiFiClient espClient;
PubSubClient mqttClient(espClient);

bool merahMenyala = false;
unsigned long lastPublishMs = 0;

void setIndikatorMerah() {
  digitalWrite(PIN_JALUR_MERAH, HIGH);
  digitalWrite(PIN_JALUR_HIJAU, LOW);
  merahMenyala = true;
}

void setIndikatorHijau() {
  digitalWrite(PIN_JALUR_MERAH, LOW);
  digitalWrite(PIN_JALUR_HIJAU, HIGH);
  merahMenyala = false;
}

void connectWiFi() {
  if (WiFi.status() == WL_CONNECTED) return;

  Serial.print("Menghubungkan ke Wi-Fi");
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }
  Serial.println();
  Serial.print("Wi-Fi terhubung! IP ESP32: ");
  Serial.println(WiFi.localIP());
}

void connectMqtt() {
  while (!mqttClient.connected()) {
    Serial.print("Menghubungkan ke MQTT Broker...");
    String clientId = String(DEVICE_ID) + "-" + String(random(0xffff), HEX);
    if (mqttClient.connect(clientId.c_str())) {
      Serial.println(" terhubung!");
    } else {
      Serial.print(" gagal, rc=");
      Serial.print(mqttClient.state());
      Serial.println(" coba lagi 3 detik...");
      delay(3000);
    }
  }
}

void setup() {
  Serial.begin(115200);
  dht.begin();

  pinMode(PIN_JALUR_MERAH, OUTPUT);
  pinMode(PIN_JALUR_HIJAU, OUTPUT);
  digitalWrite(PIN_JALUR_MERAH, LOW);
  digitalWrite(PIN_JALUR_HIJAU, LOW);

  connectWiFi();
  mqttClient.setServer(MQTT_SERVER, MQTT_PORT);
}

void loop() {
  connectWiFi();
  if (!mqttClient.connected()) {
    connectMqtt();
  }
  mqttClient.loop();

  unsigned long now = millis();
  if (now - lastPublishMs < INTERVAL_KIRIM_MS) {
    return;
  }
  lastPublishMs = now;

  float suhu = dht.readTemperature();

  if (isnan(suhu)) {
    Serial.println("Gagal baca DHT22!");
    if (merahMenyala) {
      setIndikatorMerah();
    }
    return;
  }

  bool isLow = (suhu < BATAS_SUHU);
  if (isLow) {
    setIndikatorMerah();
  } else {
    setIndikatorHijau();
  }

  Serial.print("Suhu saat ini: ");
  Serial.print(suhu, 1);
  Serial.print(" °C | Status: ");
  Serial.println(isLow ? "LOW" : "NORMAL");

  JsonDocument doc;
  doc["device_id"] = DEVICE_ID;
  doc["temperature"] = suhu;
  doc["unit"] = "C";
  doc["status"] = isLow ? "low" : "normal";

  char payload[160];
  serializeJson(doc, payload, sizeof(payload));

  bool terkirim = mqttClient.publish(MQTT_TOPIC, payload);
  Serial.print("Publish ke [");
  Serial.print(MQTT_TOPIC);
  Serial.print("]: ");
  Serial.print(payload);
  Serial.println(terkirim ? " -> OK" : " -> GAGAL");
}
