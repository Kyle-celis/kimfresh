#include <Arduino.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <NimBLEDevice.h>
#include <LittleFS.h>
#include <esp_system.h>

// ---------- PINS ----------
#define SDA_PIN 21
#define SCL_PIN 22
#define RX_PIN 16
#define TX_PIN 17
#define DE_PIN 18
#define RE_PIN 19

// ---------- CONFIG ----------
#define SENSOR_ADDRESS 1
#define BAUD_RATE 9600
const float BAD_TEMP = 10.0;

// Store roughly 11 hours at one reading every 20 seconds.
const uint32_t MAX_STORED_RECORDS = 2000;
const char* LOG_PATH = "/sensor_log.bin";

// ---------- OBJECTS ----------
LiquidCrystal_I2C lcd(0x27, 16, 2);
HardwareSerial rs485(1);

// ---------- BLE ----------
NimBLEServer* pServer = NULL;
NimBLECharacteristic* pCharacteristic = NULL;
NimBLECharacteristic* pCommandCharacteristic = NULL;
bool bleConnected = false;

// ---------- STORED DATA ----------
struct __attribute__((packed)) SensorRecord {
  uint32_t session;
  uint32_t seq;
  uint32_t epoch;       // 0 until the phone supplies wall-clock time
  uint32_t delivery_id; // active delivery when the reading was buffered
  float temperature;
  float humidity;
  uint8_t alert;
};

uint32_t bootSession = 0;
uint32_t nextSeq = 1;
uint32_t storedCount = 0;
uint32_t activeDeliveryId = 0;
volatile bool syncRequested = false;
volatile bool clearRequested = false;
bool syncing = false;

// Phone-supplied clock. Until TIME is received, epoch is stored as 0 and the
// app reconstructs timestamps from the record sequence at 20-second spacing.
volatile bool timeSynced = false;
volatile uint32_t timeBaseEpoch = 0;
volatile uint32_t timeBaseMillis = 0;

// ---------- STATE ----------
uint16_t reg1 = 0;
uint16_t reg2 = 0;
bool sensorOK = false;
bool isAlert = false;

uint32_t currentEpoch() {
  if (!timeSynced) return 0;
  return timeBaseEpoch + ((millis() - timeBaseMillis) / 1000UL);
}

void notifyData(const String& data) {
  if (!bleConnected || pCharacteristic == nullptr) return;
  pCharacteristic->setValue(data.c_str());
  pCharacteristic->notify();
}

uint32_t countStoredRecords() {
  File file = LittleFS.open(LOG_PATH, FILE_READ);
  if (!file) return 0;
  uint32_t count = file.size() / sizeof(SensorRecord);
  file.close();
  return count;
}

void appendStoredRecord(float temperature, float humidity, bool alert) {
  if (storedCount >= MAX_STORED_RECORDS) {
    Serial.println("Stored sensor buffer is full; reading not saved");
    return;
  }

  SensorRecord record;
  record.session = bootSession;
  record.seq = nextSeq++;
  record.epoch = currentEpoch();
  record.delivery_id = activeDeliveryId;
  record.temperature = temperature;
  record.humidity = humidity;
  record.alert = alert ? 1 : 0;

  File file = LittleFS.open(LOG_PATH, FILE_APPEND);
  if (!file) {
    Serial.println("Failed to open sensor log for append");
    return;
  }

  size_t written = file.write((const uint8_t*)&record, sizeof(record));
  file.close();

  if (written == sizeof(record)) {
    storedCount++;
    Serial.printf("Stored reading %lu (%lu pending)\n",
                  (unsigned long)record.seq, (unsigned long)storedCount);
  } else {
    Serial.println("Failed to write complete sensor record");
  }
}

// Sends buffered records one at a time. The phone ACKs only after it has
// persisted the batch, so a dropped connection never loses device data.
void processStoredSync() {
  if (!syncRequested || syncing || !bleConnected) return;
  syncRequested = false;
  syncing = true;

  File file = LittleFS.open(LOG_PATH, FILE_READ);
  uint32_t total = file ? (file.size() / sizeof(SensorRecord)) : 0;

  notifyData("SYNC_BEGIN|" + String((unsigned long)total));
  Serial.printf("Stored sync started: %lu records\n", (unsigned long)total);

  for (uint32_t i = 0; i < total; i++) {
    SensorRecord record;
    if (file.read((uint8_t*)&record, sizeof(record)) != sizeof(record)) {
      Serial.println("Stored sync stopped: short read");
      break;
    }

    String message = "S|" +
                     String((unsigned long)record.session) + "|" +
                     String((unsigned long)record.seq) + "|" +
                     String((unsigned long)record.epoch) + "|" +
                     String(record.temperature, 1) + "|" +
                     String(record.humidity, 1) + "|" +
                     String(record.alert) + "|" +
                     String((unsigned long)record.delivery_id);
    notifyData(message);
    delay(25);

    if (!bleConnected) {
      Serial.println("Stored sync interrupted by disconnect");
      if (file) file.close();
      syncing = false;
      return;
    }
  }

  if (file) file.close();
  notifyData("SYNC_END|" + String((unsigned long)total));
  syncing = false;
  Serial.printf("Stored sync sent: %lu records\n", (unsigned long)total);
}

void processClearRequest() {
  if (!clearRequested) return;
  clearRequested = false;

  if (LittleFS.remove(LOG_PATH)) {
    Serial.println("Stored sensor log cleared after ACK");
  } else {
    Serial.println("Stored sensor log clear failed or file missing");
  }
  storedCount = 0;
  nextSeq = 1;
  notifyData("SYNC_ACKED");
}

// ---------- SENSOR READ ----------
bool readSensor() {
  while (rs485.available()) {
    rs485.read();
  }

  // Modbus RTU request: address 1, function 04, starting register 0x0001, read 2 registers.
  byte request[] = {
    SENSOR_ADDRESS, 0x04,
    0x00, 0x01,
    0x00, 0x02,
    0x20, 0x0B
  };

  digitalWrite(RE_PIN, HIGH);
  digitalWrite(DE_PIN, HIGH);
  delay(2);

  rs485.write(request, sizeof(request));
  rs485.flush();

  digitalWrite(DE_PIN, LOW);
  digitalWrite(RE_PIN, LOW);

  delay(300);

  byte response[9];
  int count = 0;

  while (rs485.available() && count < 9) {
    response[count++] = rs485.read();
  }

  if (count != 9 ||
      response[0] != SENSOR_ADDRESS ||
      response[1] != 0x04 ||
      response[2] != 0x04) {
    return false;
  }

  reg1 = ((uint16_t)response[3] << 8) | response[4];
  reg2 = ((uint16_t)response[5] << 8) | response[6];

  return true;
}

// ---------- BLE CALLBACKS ----------
class MyServerCallbacks : public NimBLEServerCallbacks {
  void onConnect(NimBLEServer* pServer, NimBLEConnInfo& connInfo) override {
    bleConnected = true;
    Serial.println("Phone connected!");

    if (pCharacteristic) {
      delay(300);
      String data = "CONNECTED|" + String((unsigned long)storedCount) +
                    "|" + String((unsigned long)bootSession);
      pCharacteristic->setValue(data.c_str());
      pCharacteristic->notify();
      Serial.println("Sent: CONNECTED");
    }
  }

  void onDisconnect(NimBLEServer* pServer, NimBLEConnInfo& connInfo, int reason) override {
    bleConnected = false;
    syncing = false;
    Serial.println("Phone disconnected - advertising again");
    NimBLEDevice::getAdvertising()->start();
  }
};

class CommandCallbacks : public NimBLECharacteristicCallbacks {
  void onWrite(NimBLECharacteristic* pChar, NimBLEConnInfo& connInfo) override {
    String value = pChar->getValue().c_str();
    value.trim();
    Serial.println("Command received: " + value);

    if (value.startsWith("TIME:")) {
      uint32_t epoch = (uint32_t)value.substring(5).toInt();
      if (epoch > 0) {
        timeBaseEpoch = epoch;
        timeBaseMillis = millis();
        timeSynced = true;
        notifyData("TIME_OK");
        Serial.printf("Clock synced to %lu\n", (unsigned long)epoch);
      }
      return;
    }

    if (value.startsWith("DELIVERY:")) {
      activeDeliveryId = (uint32_t)value.substring(9).toInt();
      notifyData("DELIVERY_OK|" + String((unsigned long)activeDeliveryId));
      Serial.printf("Active delivery set to %lu\n", (unsigned long)activeDeliveryId);
      return;
    }

    if (value == "SYNC") {
      syncRequested = true;
      return;
    }

    if (value == "ACK") {
      clearRequested = true;
      return;
    }
  }
};

// ---------- SETUP ----------
void setup() {
  Serial.begin(115200);
  delay(1000);
  Serial.println("\n=== KimFresh IoT - RS485 + LCD + BLE ===");

  if (!LittleFS.begin(true)) {
    Serial.println("LittleFS mount failed; stored sync disabled");
  }

  bootSession = esp_random();
  if (bootSession == 0) bootSession = 1;
  storedCount = countStoredRecords();
  if (storedCount > MAX_STORED_RECORDS) storedCount = MAX_STORED_RECORDS;
  Serial.printf("Session %lu, %lu stored readings recovered\n",
                (unsigned long)bootSession, (unsigned long)storedCount);

  // Initialize LCD
  Wire.begin(SDA_PIN, SCL_PIN);
  lcd.init();
  lcd.backlight();
  lcd.setCursor(0, 0);
  lcd.print("KimFresh System");
  lcd.setCursor(0, 1);
  lcd.print("Starting...");
  delay(1500);
  lcd.clear();

  // Initialize RS485
  pinMode(DE_PIN, OUTPUT);
  pinMode(RE_PIN, OUTPUT);
  digitalWrite(DE_PIN, LOW);
  digitalWrite(RE_PIN, LOW);
  rs485.begin(BAUD_RATE, SERIAL_8N1, RX_PIN, TX_PIN);

  // Initialize BLE
  NimBLEDevice::init("Kimchi_Monitor");
  NimBLEDevice::setMTU(100);

  pServer = NimBLEDevice::createServer();
  pServer->setCallbacks(new MyServerCallbacks());

  NimBLEService* pService = pServer->createService("ABCD");

  pCharacteristic = pService->createCharacteristic(
    "1234",
    NIMBLE_PROPERTY::READ | NIMBLE_PROPERTY::NOTIFY
  );
  pCharacteristic->setValue("Waiting for sensor...");

  pCommandCharacteristic = pService->createCharacteristic(
    "5678",
    NIMBLE_PROPERTY::WRITE
  );
  pCommandCharacteristic->setCallbacks(new CommandCallbacks());

  pService->start();

  NimBLEAdvertising* pAdvertising = NimBLEDevice::getAdvertising();

  // 1. Setup the Scan Response
  NimBLEAdvertisementData scanRespData;
  scanRespData.setName("Kimchi_Monitor");
  pAdvertising->setScanResponseData(scanRespData);

  // 2. Enable scan response
  pAdvertising->enableScanResponse(true);

  // 3. Setup the main Advertisement packet
  NimBLEAdvertisementData advData;
  advData.addServiceUUID(NimBLEUUID("ABCD"));
  pAdvertising->setAdvertisementData(advData);

  // 4. Start broadcasting
  pAdvertising->start();

  Serial.println("BLE advertising as Kimchi_Monitor");
}

// ---------- MAIN LOOP ----------
void loop() {
  sensorOK = readSensor();
  lcd.clear();

  if (sensorOK) {
    float temperature = reg1 / 10.0;
    float humidity = reg2 / 10.0;
    isAlert = (temperature >= BAD_TEMP);

    Serial.printf("Temp: %.1f C | Hum: %.1f %%\n", temperature, humidity);

    // --- UPDATE LCD ---
    lcd.setCursor(0, 0);
    lcd.print("Temp: ");
    lcd.print(temperature, 1);
    lcd.print((char)223); // Degree symbol
    lcd.print("C");

    lcd.setCursor(0, 1);
    lcd.print("Hum:  ");
    lcd.print(humidity, 1);
    lcd.print("%");

    // --- SEND VIA BLE OR STORE LOCALLY ---
    if (bleConnected && pCharacteristic) {
      String data = "T:" + String(temperature, 1) + "C H:" + String(humidity, 1) + "%";
      data += isAlert ? " !" : " OK";
      pCharacteristic->setValue(data.c_str());
      pCharacteristic->notify();
      Serial.println("Sent via BLE: " + data);
    } else {
      appendStoredRecord(temperature, humidity, isAlert);
    }
  } else {
    Serial.println("Sensor read failed");
    lcd.setCursor(0, 0);
    lcd.print("Sensor Error");
    lcd.setCursor(0, 1);
    lcd.print("Check RS485");
  }

  processStoredSync();
  processClearRequest();

  delay(20000);
}
