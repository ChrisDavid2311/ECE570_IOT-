#include <HCSR04.h>

// Function Declarations
void setupProximitySensor();
float readDistanceCm();

// GPIO pins
const int trigPin = D5;
const int echoPin = D6;

//define sound velocity in cm/uS
#define SOUND_VELOCITY 0.034
#define CM_TO_INCH 0.393701

// Threshold in cm that determines if cat is present
#define CAT_DETECTED_DISTANCE 10