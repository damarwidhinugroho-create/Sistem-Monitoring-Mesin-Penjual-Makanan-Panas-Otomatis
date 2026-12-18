
#include <Arduino.h>
#include <WiFi.h>
#include <PubSubClient.h>
#include <ArduinoJson.h>
#include <DHT.h>

// KONFIGURASI WI-FI & MQTT

const char* WIFI_SSID = "Polibatam TA L12";
const char* WIFI_PASSWORD = "";

const char* MQTT_SERVER = "10.127.236.233";
const int MQTT_PORT = 1883;
const char* MQTT_TOPIC = "vending/temp/telemetry";
const char* DEVICE_ID = "ESP32-vending-politeknik";

// KONFIGURASI SENSOR & PIN

#define DHTPIN 15
#define DHTTYPE DHT22

const int PIN_JALUR_MERAH = 5;
const int PIN_JALUR_HIJAU = 4;
const int PIN_BUZZER = 18;

// KONFIGURASI SISTEM

const float BATAS_SUHU = 31.0;
const unsigned long INTERVAL_KIRIM_MS = 5000;
const unsigned long INTERVAL_BUZZER_MS = 500;
const unsigned long INTERVAL_WIFI_MS = 5000;
const unsigned long INTERVAL_MQTT_MS = 3000;

const int FREKUENSI_BUZZER = 2000;

DHT dht(DHTPIN, DHTTYPE);

WiFiClient espClient;
PubSubClient mqttClient(espClient);

unsigned long lastPublishMs = 0;
unsigned long lastWiFiAttemptMs = 0;
unsigned long lastMqttAttemptMs = 0;
unsigned long lastBuzzerMs = 0;

bool buzzerState = false;
bool kondisiSuhuRendah = false;
bool dataSuhuValid = false;

float suhuTerakhir = 0;

// INDIKATOR LED

void setIndikatorMerah() {
  digitalWrite(PIN_JALUR_MERAH, HIGH);
  digitalWrite(PIN_JALUR_HIJAU, LOW);
}

void setIndikatorHijau() {
  digitalWrite(PIN_JALUR_MERAH, LOW);
  digitalWrite(PIN_JALUR_HIJAU, HIGH);
}

// PASSIVE BUZZER

void buzzerON() {
  ledcWriteTone(0, FREKUENSI_BUZZER);
}

void buzzerOFF() {
  ledcWriteTone(0, 0);
}

void kontrolBuzzer() {
  if (!dataSuhuValid || !kondisiSuhuRendah) {
    buzzerOFF();
    buzzerState = false;
    return;
  }

  unsigned long now = millis();

  if (now - lastBuzzerMs >= INTERVAL_BUZZER_MS) {
    lastBuzzerMs = now;
    buzzerState = !buzzerState;

    if (buzzerState) {
      buzzerON();
    } else {
      buzzerOFF();
    }
  }
}

// KONEKSI WI-FI

void connectWiFi() {
  Serial.print("MAC ESP32: ");
  Serial.println(WiFi.macAddress());

  Serial.print("SSID yang digunakan: ");
  Serial.println(WIFI_SSID);

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  int percobaan = 0;

  while (WiFi.status() != WL_CONNECTED && percobaan < 20) {
    delay(500);
    Serial.print(".");
    percobaan++;
  }

  Serial.println();

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("Wi-Fi berhasil terhubung!");

    Serial.print("IP ESP32: ");
    Serial.println(WiFi.localIP());

    Serial.print("Gateway ESP32: ");
    Serial.println(WiFi.gatewayIP());

    Serial.print("Subnet ESP32: ");
    Serial.println(WiFi.subnetMask());

  } else {
    Serial.println("Wi-Fi GAGAL terhubung!");

    Serial.print("Status Wi-Fi: ");
    Serial.println(WiFi.status());
  }
}

// KONEKSI MQTT

void connectMqtt() {
  if (WiFi.status() != WL_CONNECTED) {
    return;
  }

  Serial.print("Menghubungkan ke MQTT Broker...");

  String clientId = String(DEVICE_ID) + "-" +
                    String(random(0xffff), HEX);

  if (mqttClient.connect(clientId.c_str())) {
    Serial.println(" terhubung!");
  } else {
    Serial.print(" gagal, rc=");
    Serial.println(mqttClient.state());
  }
}

// PEMBACAAN SENSOR DAN PENGIRIMAN MQTT

void bacaSensorDanKirim() {
  float suhu = dht.readTemperature();

  if (isnan(suhu)) {
    Serial.println("Gagal baca DHT22!");
    dataSuhuValid = false;
    kondisiSuhuRendah = false;
    buzzerOFF();
    buzzerState = false;
    return;
  }

  suhuTerakhir = suhu;
  dataSuhuValid = true;

  kondisiSuhuRendah = (suhu < BATAS_SUHU);

  // INDIKATOR LED

  if (kondisiSuhuRendah) {
    setIndikatorMerah();
  } else {
    setIndikatorHijau();
  }

  // TAMPILKAN DATA SUHU

  Serial.print("Suhu saat ini: ");
  Serial.print(suhu, 1);
  Serial.print(" °C | Status: ");
  Serial.println(kondisiSuhuRendah ? "LOW" : "NORMAL");

  // BUAT JSON

  JsonDocument doc;

  doc["device_id"] = DEVICE_ID;
  doc["temperature"] = suhu;
  doc["unit"] = "C";
  doc["status"] = kondisiSuhuRendah ? "low" : "normal";

  char payload[160];

  serializeJson(doc, payload, sizeof(payload));

  // KIRIM DATA MQTT

  if (mqttClient.connected()) {
    bool terkirim = mqttClient.publish(MQTT_TOPIC, payload);

    Serial.print("Publish ke [");
    Serial.print(MQTT_TOPIC);
    Serial.print("]: ");
    Serial.print(payload);

    Serial.println(terkirim ? " -> OK" : " -> GAGAL");
  }
}

// SETUP

void setup() {
  Serial.begin(115200);

  dht.begin();

  pinMode(PIN_JALUR_MERAH, OUTPUT);
  pinMode(PIN_JALUR_HIJAU, OUTPUT);
  pinMode(PIN_BUZZER, OUTPUT);

  // PWM Passive Buzzer - ESP32 Core 2.x

  ledcSetup(0, FREKUENSI_BUZZER, 8);
  ledcAttachPin(PIN_BUZZER, 0);
  ledcWriteTone(0, 0);

  digitalWrite(PIN_JALUR_MERAH, LOW);
  digitalWrite(PIN_JALUR_HIJAU, LOW);

  mqttClient.setServer(MQTT_SERVER, MQTT_PORT);

  connectWiFi();
}

// LOOP UTAMA

void loop() {

  unsigned long now = millis();

  // KONTROL BUZZER BERJALAN TERUS

  kontrolBuzzer();

  // PERIKSA KONEKSI WI-FI

  if (WiFi.status() != WL_CONNECTED) {

    buzzerOFF();
    buzzerState = false;

    if (now - lastWiFiAttemptMs >= INTERVAL_WIFI_MS) {
      lastWiFiAttemptMs = now;

      Serial.println("Wi-Fi terputus. Mencoba koneksi ulang...");
      connectWiFi();
    }

    return;
  }

  // PERIKSA KONEKSI MQTT

  if (!mqttClient.connected()) {

    if (now - lastMqttAttemptMs >= INTERVAL_MQTT_MS) {
      lastMqttAttemptMs = now;
      connectMqtt();
    }

    return;
  }

  mqttClient.loop();

  // PEMBACAAN SENSOR DAN PENGIRIMAN DATA SETIAP 5 DETIK

  if (now - lastPublishMs >= INTERVAL_KIRIM_MS) {
    lastPublishMs = now;

    bacaSensorDanKirim();
  }
}
