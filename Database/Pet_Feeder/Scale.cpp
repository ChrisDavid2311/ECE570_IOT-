#include "HX711.h"

//Calibration factor for HX711
#define FOODBOWL_OFFSET 1597792.00     // This value is obtained using calibrateScale()
#define CONV_FACTOR 1397.3501           // ^^


// Results for 2.5lb weight
// Raw value (offset removed): 1584595
// Scale factor: 1397.35

//Connecting GPIOs
#define DOUT D7
#define SCK D8

// Scale Object
HX711 scale;

void setupScale();
void calibrateScale();
long readWeight();
void refillScaleAdjustment();

float refillWarningWeight = 15.0; // Weight threshold before alerting user it's too low, in grams
float currentFoodWeight = 0.0;
float previousFoodWeight = 0.0;
float startingFoodWeight = 0.0;

// Setup sensor using previously-determined Conversion Factor
void setupScale() {
    scale.begin(DOUT, SCK);
    scale.set_scale(CONV_FACTOR);
    
    scale.set_offset(FOODBOWL_OFFSET);
    Serial.print("Offset set: ");
    Serial.println(scale.get_offset());
    Serial.println("Setup complete!");
}

// Only use once, to determine OFFSET and CONV_FACTOR
void calibrateScale() {
    scale.begin(DOUT,SCK);

    Serial.println("\n=== HX711 Calibration ===");
    Serial.println("Remove all weight from the scale.");
    Serial.println("Send any character to tare...");
    while (!Serial.available()) { delay(10); }
    while (Serial.available()) Serial.read();

    scale.set_scale();   // reset scale factor to 1
    scale.tare(20);      // average 20 readings for the offset
    Serial.print("Offset set: ");
    Serial.println(scale.get_offset());

    Serial.println("\nPlace a KNOWN weight on the scale.");
    Serial.println("Type its weight (e.g. 500 for 500 g) and press enter...");

    // Loop forever to test offset/scale factor using different known weights
    while(true) {
        if (Serial.available()) {
            float knownWeight = Serial.parseFloat();
            while (Serial.available()) Serial.read();

            if (knownWeight > 0) {
                long raw = scale.get_value(20);  // average of 20, offset already subtracted
                float factor = raw / knownWeight;

                Serial.println("\n--- Result ---");
                Serial.print("Raw value (offset removed): ");
                Serial.println(raw);
                Serial.print("Scale factor: ");
                Serial.println(factor, 4);

                scale.set_scale(factor);
                Serial.print("Check reading: ");
                Serial.println(scale.get_units(10), 2);
                Serial.println("\nEnter another weight to recalibrate, or note the factor above.");
            }
        }

    }
}

long readWeight() {
    return scale.get_units(10);  // Take average of 10 readings
}

void refillScaleAdjustment() {
    currentFoodWeight = readWeight();
    Serial.println("Refill complete! Current food weight: " + String(currentFoodWeight) + " grams");
}