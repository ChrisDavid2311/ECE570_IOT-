#include <Arduino.h>
#include <ESP8266WiFi.h>
#include <ESP8266HTTPClient.h>
#include <cmath>
#include <ArduinoJson.h>
#include <base64.h>
#include "PrivateCredentials.h"

/*
;-----------------------------------------------------------------------------
; Main Program:
;-----------------------------------------------------------------------------
*/

// Function Declarations
void wifiConnect();
void sendData(String nodeName, String date, float distance, int lightRaw, bool lightOn);
void checkSwitches();
String getDateFromTimezone(String timezone);
String parseTimeAPIResponse(String jsonResponse);

// WiFi information
String SSID = CHRISTY_HS_SSID;
String PW = CHRISTY_HS_PW;

WiFiClient client;

String uploadURL = "https://chrisdavid2311.com/petfeed/ingest.php?";
String uploadToken = "onlylucascanaccess";

String successfulResponse = "DATA UPLOAD SUCCESSFUL";
String timeReceivedResponse = "TIME RECEIVED ALREADY EXISTS.";

const int CODE_ATE = 1;
const int CODE_REFILL = -1;

void wifiConnect() {
  WiFi.begin(SSID, PW);
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }
  Serial.println("");
  Serial.println("WiFi connected");
  Serial.println("IP address: ");
  Serial.println(WiFi.localIP());
  Serial.printf("Signal Strength (RSSI): %d dBm\n", WiFi.RSSI());
}

void sendData(float ATE_g, int duration_s, int code) {
  while(WiFi.status() != WL_CONNECTED) {
    Serial.println("WiFi not connected, trying again in 30s");
    delay(30000); // Wait for 30 seconds before retrying
  }
  if(WiFi.status() == WL_CONNECTED) {
    WiFiClientSecure client;
    client.setInsecure(); // Disable SSL certificate verification
    HTTPClient https;


    // String query = "ATE_g=" + String(ATE_g) + "&duration_s=" + String(duration_s) + "&code=" + String(code);
    // String fullURL = uploadURL + query;    // Use this for unencoded query
    // Serial.println("Sending data: " + fullURL);
    
    // Craft JSON payload
    JsonDocument doc;
    doc["ATE_g"] = ATE_g;
    doc["duration_s"] = duration_s;
    doc["code"] = code;

    String jsonPayload;
    serializeJson(doc, jsonPayload);

    Serial.println("Sending JSON payload: " + jsonPayload);

    if(https.begin(client, uploadURL)) {
        https.addHeader("X-Device-Token", uploadToken);

        int httpCode = https.POST(jsonPayload);

        Serial.println("Response Code: <--- " + String(httpCode));
        String payload = https.getString();
        while(httpCode != 201) {
          Serial.println("Error on HTTP request, retrying in 30s...");
          Serial.println("Response Payload: <--- " + payload);
          delay(30000); // Wait for 30 seconds before retrying
          httpCode = https.POST(jsonPayload);
          Serial.println("Response Code: <--- " + String(httpCode));
        }
        
        Serial.println("Response Payload: <--- " + payload);

        https.end();
    }

  } else {
    Serial.println("WiFi not connected");
  }
}

// Get current date in dateTime format using TimeAPI
String getDateFromTimezone(String timezone) {
  while(WiFi.status() != WL_CONNECTED) {
    Serial.println("WiFi not connected, trying again in 30s");
    delay(30000); // Wait for 30 seconds before retrying
  }
  if(WiFi.status() == WL_CONNECTED) {
    WiFiClientSecure client;
    client.setInsecure(); // Disable SSL certificate verification
    HTTPClient https;

    String apiURL = "https://timeapi.io/api/Time/current/zone?timeZone=" + timezone;
    if(https.begin(client, apiURL)) {
        int httpCode = https.GET();

        if(httpCode > 0) {
          // Successful response, parse JSON
          String payload = https.getString();
          return parseTimeAPIResponse(payload);
        } else {
            Serial.println("Error on HTTP request");
        }
        https.end();
    }

  } else {
    Serial.println("WiFi not connected");
  }
  return "2025-12-08%2012:00:32"; // Placeholder date
}

// String parseTimeAPIResponse(String jsonResponse) {
//   DynamicJsonDocument doc(1024);
//   deserializeJson(doc, jsonResponse);
//   String dateTimeRaw = doc["dateTime"];
//   size_t pos = dateTimeRaw.indexOf('.');
//   String dateTimeFixed = dateTimeRaw.substring(0, pos);
//   pos = dateTimeFixed.indexOf('T');
//   dateTimeFixed.replace("T", "%20");
//   // Serial.println("FIXED: " + dateTimeFixed);
//   return dateTimeFixed;
// }