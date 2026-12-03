#include <Arduino.h>

// Pins used for switches
const int powerBtnPin = D3;
const int refillBtnPin = D4;

// Button states
int prevPowerBtnState = HIGH;  // HIGH means not pressed, LOW means pressed
int prevRefillBtnState = HIGH;  // HIGH means not pressed, LOW means pressed

// Function declarations
void setupSwitches();
int readButtonState(int buttonPin);

void setupSwitches() {
    pinMode(refillBtnPin, INPUT_PULLUP);     // Set button pin as input with internal pull-up resistor
    pinMode(powerBtnPin, INPUT_PULLUP);     // Set button pin as input with internal pull-up resistor
}

// Read button state, returns HIGH if not pressed, LOW if pressed
int readButtonState(int buttonPin) {
  return digitalRead(buttonPin); 
}