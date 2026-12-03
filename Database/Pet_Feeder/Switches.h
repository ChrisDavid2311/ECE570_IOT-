#include <Arduino.h>

// Pins used for switches
const int powerBtnPin = D3;
const int refillBtnPin = D4;

// Function declarations
void setupSwitches();
int readButtonState(int buttonPin);