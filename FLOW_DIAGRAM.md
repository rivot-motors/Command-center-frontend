# Command Center Dashboard - Flow Diagram

## Overview
Real-time vehicle monitoring dashboard with WebSocket connectivity, statistics tracking, and vehicle grid display.

---

## 1. WebSocket Data Inflow

### Primary Feed: `wss://cc.rivotmotors.com/live/all`
- **Message Types:**
  - `vehicles_state` - Array of all vehicle states
  - `vehicle_state` - Single vehicle update

### Data Structure Per Vehicle
```json
{
  "vin": "ME9NP1411G3172002",
  "owner_name": "Sanjay Naik",
  "plate_num": "KA 22 HZ 2025",
  "soc": 45.2,
  "bat_voltage": 75.4,
  "charging_status": "0;0;0",
  "day_km": "34.2;53.4",
  "lat_long": "15.902673, 74.552606",
  "odometer": 3853.4,
  "reco_engine": "0.0,0.012499999,308.625",
  "time": "2026-11-23T08:47:42.951Z",
  "uptime": "0d 11:16:15"
}
```

### Secondary Feed: `wss://cc.rivotmotors.com/live` (RealTimeChart)
- Speed/gauge data per VIN
- Charging current monitoring

---

## 2. Data Processing Flow (Nxdetails)

### Step 1: WebSocket Message Received
```
ws.onmessage → JSON.parse(event.data) → message.type
```

### Step 2: Vehicle State Parsing
```
message.type === "vehicles_state"
  → message.data [array] → map each item to:
    { vinnumber, ownername, soc, batvoltage, odo, uptime, ... }
  
  → Filter: isValidVin(vinnumber) [length === 17]
  
  → Update wsVinsRef[current Set of VINs]
  
  → setVehicles(snapshot.map(...)) [merge with prev]
  
  → setLoading(false)
```

### Step 3: Individual Vehicle Update
```
message.type === "vehicle_state"
  → Extract vin from message.vin
  
  → prev.map(v) → update matching VIN with:
    { soc, batvoltage, odo, uptime, recoengine, lat_long, time, ownername }
  
  → Non-matching vehicles kept as-is
```

### Step 4: Derived Counts Calculation
```
const validVehicles = vehicles.filter(isValidVin)

const totalCount = validVehicles.length

const onRoadCount = validVehicles.filter(hasPlateNumber).length

const inPlantCount = validVehicles.length - onRoadCount

const normalCount = onRoadCount + inPlantCount

const warningCount = 0

const criticalCount = 1

const chargingCount = validVehicles.filter(
  (v) => (v.chargingstatus || "").split(";")[0].trim() === "0"
).length

const statusCounts = vehicles.reduce(
  (acc, v) => {
    const s = getVoltageStatus(v.batvoltage)
    acc.total += 1
    if (s === "normal") acc.normal += 1
    else if (s === "warning") acc.warning += 1
    else if (s === "critical") acc.critical += 1
    else acc.offline += 1
    return acc
  },
  { total: 0, normal: 0, warning: 0, critical: 0, offline: 0 }
)
```

### Step 5: Status Filtering
```
statusFilter === "all"       → all vehicles
statusFilter === "onroad"    → hasPlateNumber(v.plate_num)
statusFilter === "inplant"   → !hasPlateNumber (by negation)
statusFilter === "offline"   → isOffline(v) [voltage check]
statusFilter === "critical"  → getVoltageStatus === "critical"
statusFilter === "riding"    → speed_kmph !== null && !isOffline(v)
```

### Step 6: Vehicle Sorting
```
sortVehicles(list, option):
  - voltage-low/high: compare batvoltage
  - odometer-low/high: compare odo
  - name-az/za: compare ownername (case-insensitive)
```

---

## 3. User Interface Flow

### A. Statistics Row (Top Bar)
```
Summary Cards Grid (lg:grid-cols-5):
  1. Total vehicles: vehicles.length
  2. Total odometer: sum of all odo values → formatted
  3. On Road: onRoadCount (has plate)
  4. In Plant: inPlantCount (no plate)
  5. Offline: statusCounts.offline
  6. Critical: statusCounts.critical
  7. Warning: statusCounts.warning
  8. Charging: chargingCount [optional/charged]
  9. Riding: ridingCount [optional]
```

### B. Status Filter Chips
```
All → show all vehicles
On Road → filter: hasPlateNumber
In Plant → filter: !hasPlateNumber
Offline → filter: voltage low/critical
Critical → filter: voltage < threshold
Normal → filter: voltage normal range
```

### C. Vehicle Grid Layout
```
lg:grid-cols-[22%_13%_19%_14%_22%_10%]
Columns: VIN | Owner | Battery | Today km | Last km | Odometer | Regen | Uptime | Location

Each vehicle row:
  - Dot color: STATUS_DOT_COLOR[voltageStatus]
  - Battery shape: BatteryShape[percent]
  - Action: onVehicleSelect(vin) → open detail panel
```

### D. Vehicle Detail Panel
```
Selected vehicle shows:
  - VIN number
  - Owner name
  - Battery shape (SOC %)
  - Voltage display
  - Odometer
  - Today/Last day km
  - Uptime
  - Location (Google Maps link)
  - Usage sparkline (historical)
  - Regen data
```

### E. Search & Autocomplete
```
Input: "Search VIN or owner name"
  - query.length >= 2 → show suggestions
  - Suggestions from: vinnumber match OR ownername match
  - Max 8 suggestions displayed
  - onSelect → setSelectedVehicle, setSearchTerm
```

### F. Sort Selector
```
Dropdown options:
  - Sort: Status (default)
  - Name A --> Z
  - Name Z --> A
  - Battery Voltage: Low --> High
  - Battery Voltage: High --> Low
  - Odometer: Low --> High
  - Odometer: High --> Low
```

---

## 4. Error Handling Flow

### WebSocket Errors
```
ws.onerror → ws.close() → setTimeout(connect, 3000) [reconnect]

ws.onclose → if !disposed → setTimeout(connect, 3000) [reconnect]
```

### JSON Parse Errors
```
try { message = JSON.parse(event.data) } catch (err) { return }
```

### Disposal Guard
```
let disposed = false → set to true on unmount
All ws operations check: if (disposed) return/warn
```

---

## 5. Data Flow Summary

```
WebSocket (wss://cc.rivotmotors.com/live/all)
      │
      ▼
JSON Parse → message.type
      │
      ├── vehicles_state → snapshot map → setVehicles → react re-render
      │                  → wsVinsRef update → filtering
      │
      └── vehicle_state → find matching VIN → partial update → react re-render
                           │
                           ▼
                Derived counts → statusCounts → statistics cards
                           │
                           ▼
                Filter + Sort → displayedVehicles → vehicle grid
                           │
                           ▼
                Search filter → suggestion list → autocomplete
```

---

## 6. Key Constants & Configurations

### Known VIN Order
```javascript
const knownOrder = [
  "onroad",    // priority 1
  "inplant",   // priority 2
  // "charging", // commented out
  "offline",   // priority 3
  "critical",  // priority 4
  "riding",    // priority 5
]
```

### Vehicle Grid Columns
```javascript
const VEHICLE_GRID_COLUMNS = "lg:grid-cols-[22%_13%_19%_14%_22%_10%]"
```

### Voltage Status Rules
```javascript
getVoltageStatus(voltage):
  - v <= 0      → "zero"
  - v < 20      → "low"
  - v < 30      → "normal"
  - v < 40      → "high"
  - v >= 40     → "critical"
```

### STATUS_DOT_COLORS
```javascript
normal: "#10B981"    (green)
warning: "#F59E0B"   (orange)  
critical: "#EF4444"  (red)
```

### STATUS_BORDER_STYLES
```javascript
normal: "2px solid #3B82F6"
warning: "2px solid #F59E0B"
critical: "2px solid #EF4444"
```