#include <Arduino.h>
#include <CatDetector.cpp>
#include <Scale.cpp>
#include <OLED.cpp>
#include <Switches.cpp>
#include <Database.cpp>

/*

Pins used:
OLED: 
  - D1/GPIO5 (SDA)
  - D2/GPIO4 (SCL)

Cat Detector/Prox Sensor:
  - D5/GPIO14 (Trigger Pin)
  - D6/GPIO12 (Echo Pin)

Scale:
  - D7/GPIO13 (DOUT)
  - D8/GPIO15 (SCK)

Switches:
  - D3/GPIO0 (Power)
  - D4/GPIO2 (Refill)

LED:
  - GPIO3 (Empty Bowl Warning)

*/

#define CALIBRATION_MODE 0

const int LED_PIN = 3;
bool LED_ON = false;

int POWER_ON = 0;

// Function Declarations
bool checkPower();
bool checkRefill();
bool emptyBowl();
void checkEmptyBowl();
void handleCurrentState(unsigned long now);

// Set states for state machine
enum State {
  WAITING,
  FEEDING
};

// Set constants for state machine
const unsigned long POLLING_PERIOD = 150;     // 150 milliseconds
const unsigned long FEEDING_TIMEOUT = 3000;  // 3 seconds

// Set initial values for state machine
State state = WAITING;
unsigned long lastPoll = 0;
unsigned long feedStartTime = 0;
unsigned long timeoutStartTime = 0;



void setup() {
  Serial.begin(9600);
  // If CALIBRATION_MODE set, calibrate scale
  if(CALIBRATION_MODE) {
    calibrateScale(); // Will never exit
  }

  // Setup all our peripherals
  pinMode(LED_PIN, OUTPUT);
  digitalWrite(LED_PIN, LOW);
  setupScale();
  setupProximitySensor();
  setupOLED();
  setupSwitches();
  wifiConnect();

}

void loop() {
  unsigned long now = millis();

  checkPower();
  checkRefill();

  // Check if system should be on or off more often than the polling period
  if(now - lastPoll < POLLING_PERIOD) {
    // Check if power or refill button is pressed
    return; 
  } 
  lastPoll = now;

  if(!POWER_ON) {
    return;
  }

  previousFoodWeight = currentFoodWeight;
  currentFoodWeight = readWeight();
  checkEmptyBowl();

  handleCurrentState(now);
}

bool checkPower() {
  // int powerBtnState = readButtonState(powerBtnPin);
  int powerBtnState = digitalRead(powerBtnPin); // Directly read the pin state
  if(powerBtnState == LOW && prevPowerBtnState == HIGH) {
    POWER_ON = !POWER_ON;
    Serial.print("Power state changed to: ");
    Serial.println(POWER_ON ? "ON" : "OFF");
  } 
  prevPowerBtnState = powerBtnState;
  return POWER_ON;
}

bool checkRefill() {
  // Check if refill button is pressed
  // int refillBtnState = readButtonState(refillBtnPin);
  int refillBtnState = digitalRead(refillBtnPin); // Directly read the pin state
  if(refillBtnState == LOW && prevRefillBtnState == HIGH) {
    Serial.println("Refill button pressed, recording event and adjusting scale...");
    refillScaleAdjustment();
    displayRecentOp(EVENT_REFILL);
    Serial.println("\n\nRefill complete! Upload Data:\nduration_s: -1\nATE_g: " + String(currentFoodWeight) + " grams\ncode: -1\n\n");
    sendData(currentFoodWeight, -1, CODE_REFILL);
    // delay(1000);
    prevRefillBtnState = refillBtnState;
    return true;
  } 
  prevRefillBtnState = refillBtnState;
  return false;
}

bool emptyBowl() {
  return currentFoodWeight < refillWarningWeight;
}

void checkEmptyBowl() {
  if(emptyBowl()) {
      LED_ON = true;
      digitalWrite(LED_PIN, HIGH);
      displayRecentOp(EVENT_LOW);
    } else {
      LED_ON = false;
      digitalWrite(LED_PIN, LOW);
    }
}

void handleCurrentState(unsigned long now) {
  if(!POWER_ON) {
    return;
  }

  switch(state) {
    case WAITING:
      Serial.println("Waiting for cat...");
      Serial.print("Current Food Weight: ");
      Serial.print(currentFoodWeight);
      Serial.println(" grams");
      if(detectCat()) {
        // Start feeding session
        feedStartTime = now;
        timeoutStartTime = now;
        startingFoodWeight = currentFoodWeight;
        state = FEEDING;
        Serial.println("Cat detected! Starting feeding session...");
      }
    break;
    case FEEDING:
    // Serial.println("Feeding session in progress...");
      if(checkRefill()) {
        // Done if refill occurs
        state = WAITING;
      } else {
        if(detectCat()) {
          timeoutStartTime = now; // Reset timeout if food is being eaten
        } else {
          if(now - timeoutStartTime >= FEEDING_TIMEOUT) {
            // Timeout reached, see if you need to register feeding session
            if(startingFoodWeight > currentFoodWeight+4) {
              // Register feeding session
              float ATE_g = startingFoodWeight - currentFoodWeight;
              int duration_s = (int)std::round((timeoutStartTime - feedStartTime) / 1000);
              int code = CODE_ATE;
              Serial.println("\n\nFeeding session complete! Upload Data:\nduration_s: " + String(duration_s) + "\nATE_g: " + String(ATE_g) + " grams\ncode: " + String(code) + "\n\n");
              sendData(ATE_g, duration_s, code);
              displayFeedingResults(ATE_g);
              Serial.println("Feeding session complete! Data sent to database.");
              // delay(1000);
            } 
            state = WAITING; // Go back to waiting state
          }
        }
      }
    break;
  }
}