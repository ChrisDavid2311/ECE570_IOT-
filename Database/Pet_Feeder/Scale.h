#include "HX711.h"

//Calibration factor for HX711
#define OFFSET 11280.00     // This value is obtained using calibrateScale()
#define CONV_FACTOR 0.6969  // ^^

//Connecting GPIOs
#define DOUT D7
#define SCK D8

// Scale Object
HX711 scale;

void setupScale();
void calibrateScale();
int readWeight();
