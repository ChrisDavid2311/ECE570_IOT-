#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>
#include <EEPROM.h>

// Initialization Values
#define SCREEN_WIDTH 128
#define SCREEN_HEIGHT 64
#define SCREEN_ADDR 0x3C
#define RESET_OLED -1

// Define GPIO Pins
#define SDA D1
#define SCL D2

void setupOLED();
void displayRecentOp(char *operation);
void displayFeedingResults(float gramsEaten);
void displayFloat(float f);

Adafruit_SSD1306 oledScreen(SCREEN_WIDTH, SCREEN_HEIGHT, &Wire, RESET_OLED);

char* EVENT_REFILL = "REFILL";
char* EVENT_ATE = "ATE";
char* EVENT_LOW = "NO FOOD";
char LAST_EVENT[30];
int EVENT_MEMADDR = 0;

void setupOLED() {
    Wire.begin(SDA, SCL);
    EEPROM.begin(60);
    EEPROM.get(EVENT_MEMADDR, LAST_EVENT);

    if (!oledScreen.begin(SSD1306_SWITCHCAPVCC, SCREEN_ADDR)) {
        Serial.println(F("SSD1306 allocation failed"));
    }

    oledScreen.clearDisplay();
    oledScreen.setTextSize(1);
    oledScreen.setTextColor(SSD1306_WHITE);
    oledScreen.setCursor(0, 0);
    // oledScreen.println(F("OLED Initiated!"));
    displayRecentOp(LAST_EVENT);
    oledScreen.display();
}

void displayFloat(float f) {
    // Convert float to string
    char buffer[15];
    dtostrf(f, 6, 2, buffer);
    displayRecentOp(buffer);
}

void displayFeedingResults(float gramsEaten) {
    char message[30];
    snprintf(message, sizeof(message), "ATE %.2f GRAMS", gramsEaten);
    displayRecentOp(message);
}

void displayRecentOp(char *operation) {
    memset(LAST_EVENT, 0, sizeof(LAST_EVENT));
    snprintf(LAST_EVENT, sizeof(LAST_EVENT), "LAST EVENT: %s", operation);
    EEPROM.put(EVENT_MEMADDR, LAST_EVENT);
    EEPROM.commit();

    oledScreen.clearDisplay();
    oledScreen.setCursor(0,0);
    oledScreen.println(LAST_EVENT);
    oledScreen.display();
}