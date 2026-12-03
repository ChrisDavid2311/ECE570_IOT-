# ECE 570 IoT Smart Pet Feeder & Health Monitor

**Authors:** Lucas and Christy  
**Term:** Fall 2026  
**Project date:** December 2, 2026  
**Platform:** Hostinger

## Project Overview

This project monitors a pet’s feeding activity. An ESP8266-based device uses a scale and proximity sensor to detect feeding events. It sends event data to a PHP endpoint, which stores the data in a MySQL database hosted on Hostinger. A web dashboard displays feeding records, graphs, and consumption statistics. When a user selects **Analyze with Gemini**, PHP sends recent feeding data to Gemini and displays its summary.

## Project Status

The database, PHP event endpoint, dashboard, and Gemini analysis have been connected and demonstrated using sample events. ESP8266 hardware and firmware integration is in progress.

## Hardware

- ESP8266 microcontroller
- Digital scale with load cells
- HX711 load-cell amplifier and ADC
- IR proximity sensor
- Refill pushbutton
- Red food-empty warning LED
- Physical system power switch
- OLED display

## Software and Services

- Visual Studio Code
- ESP8266 firmware
- PHP
- MySQL
- HTML, CSS, and JavaScript
- Chart.js
- Google Gemini API
- Hostinger hosting and phpMyAdmin

## How the System Works

1. The ESP8266 reads the scale and proximity sensor and monitors the refill button.
2. When an eating event or refill is detected, the ESP8266 sends the event to the PHP endpoint over HTTPS.
3. PHP validates the event and stores it in the `FeedingEvents` MySQL table. The server adds the timestamp.
4. The dashboard reads database records and displays feeding graphs and statistics.
5. When **Analyze with Gemini** is selected, PHP sends up to the 20 most recent eating events to Gemini. The ESP8266 does not communicate with Gemini directly.

## Event Data

An eating event uses code `1`:

```json
{"duration_s":45,"ATE_g":25,"code":1}
