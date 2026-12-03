#include <HCSR04.h>
#include <algorithm>

// Function Declarations
void setupProximitySensor();
float readDistanceCm();
int detectCat();
float getMedian3(const float arr[3]);

// GPIO pins
const int trigPin = D5;
const int echoPin = D6;

//define sound velocity in cm/uS
#define SOUND_VELOCITY 0.034
#define CM_TO_INCH 0.393701

// Threshold in cm that determines if cat is present
#define CAT_DETECTED_DISTANCE 20

// Inactivity period before feeding session considered complete (in milliseconds) 
#define INACTIVITY_PERIOD 10000

// Setup proximity sensor with defined trig & echo pins
void setupProximitySensor() {
  pinMode(trigPin, OUTPUT);
  pinMode(echoPin, INPUT);
}

float readDistanceCm() {
    long duration;
    
    // Clears the trigPin
    digitalWrite(trigPin, LOW);
    delayMicroseconds(2);
    // Sets the trigPin on HIGH state for 10 micro seconds
    digitalWrite(trigPin, HIGH);
    delayMicroseconds(10);
    digitalWrite(trigPin, LOW);
    
    // Reads the echoPin, returns the sound wave travel time in microseconds
    duration = pulseIn(echoPin, HIGH);
    
    // Calculate the distance in cm
    return duration * SOUND_VELOCITY/2;
}

int detectCat() {
  float distances[3];
  for(int i = 0; i < 3; i++) {
    distances[i] = readDistanceCm();
    delay(75); // Short delay between readings
  }
  float med = getMedian3(distances);
  // Serial.print("Median Distance: ");
  // Serial.println(med);
  if(med  < CAT_DETECTED_DISTANCE) {
    return 1;
  }
  return 0;
}

float getMedian3(const float arr[3]) {
    return std::max(std::min(arr[0], arr[1]), 
                    std::min(std::max(arr[0], arr[1]), arr[2]));
}