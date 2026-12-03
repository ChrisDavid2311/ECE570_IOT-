#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>

// Initialization Values
#define SCREEN_WIDTH 128
#define SCREEN_HEIGHT 64
#define SCREEN_ADDR 0x3C
#define RESET_OLED -1

// Define GPIO Pins
#define SDA D1
#define SCL D2

void setupOLED();
void displayRecentOp();