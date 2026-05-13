# Patient Encounter REST API

This API provides endpoints for managing patient encounters in OpenEMR. It supports creating, reading, updating, and deleting patient encounter records, as well as a test UI for development.

## Endpoints

- `POST /new.php` - Create patient encounter
- `PUT /new.php` - Update patient encounter
- `GET /get.php` - Retrieve patient encounter records (with filters)
- `DELETE /delete.php` - Delete patient encounter
- `GET /test.php` - Test UI for API

## Example Request/Response

### Create Patient Encounter (POST)

**Request:**
```json
{
  "pid": 123,
  "date": "2024-01-15",
  "reason": "Annual checkup",
  "onset_date": "2024-01-15",
  "sensitivity": "",
  "pc_catid": 15,
  "facility_id": 1,
  "billing_facility": "Main Facility",
  "referral_source": "Self-referral",
  "pos_code": "11",
  "provider_id": 1,
  "create_patient_tracker": true,
  "eid": 456
}
```

**Response:**
```json
{
  "success": true,
  "message": "Patient encounter created",
  "id": 789
}
```

### Update Patient Encounter (PUT)

**Request:**
```json
{
  "id": 789,
  "pid": 123,
  "date": "2024-01-15",
  "reason": "Updated reason for visit",
  "onset_date": "2024-01-10",
  "sensitivity": "normal",
  "pc_catid": 15,
  "facility_id": 1,
  "billing_facility": "Main Facility",
  "referral_source": "Physician referral",
  "pos_code": "11",
  "provider_id": 1
}
```

**Response:**
```json
{
  "success": true,
  "message": "Patient encounter updated",
  "id": 789
}
```

### Get Patient Encounter (GET)

**Request:**
```
GET /get.php?id=789
GET /get.php?eid=456
GET /get.php?encounter=12345
```

**Response:**
```json
{
  "success": true,
  "data": {
    "id": 789,
    "uuid": "binary_uuid_data",
    "date": "2024-01-15",
    "onset_date": "2024-01-15",
    "reason": "Annual checkup",
    "facility": "Main Facility",
    "pc_catid": 15,
    "facility_id": 1,
    "billing_facility": "Main Facility",
    "sensitivity": "",
    "referral_source": "Self-referral",
    "pid": 123,
    "encounter": 12345,
    "pos_code": "11",
    "class_code": "",
    "external_id": "",
    "parent_encounter_id": null,
    "provider_id": 1,
    "discharge_disposition": null,
    "referring_provider_id": null,
    "encounter_type_code": null,
    "encounter_type_description": null
  }
}
```

## Required Fields

- `pid`: Patient ID (integer)
- `date`: Encounter date (YYYY-MM-DD format)
- `reason`: Reason for the encounter (text)

## Optional Fields

- `onset_date`: Onset date (YYYY-MM-DD format, defaults to encounter date)
- `sensitivity`: Sensitivity level (string)
- `pc_catid`: Post calendar category ID (integer)
- `facility_id`: Facility ID (integer)
- `billing_facility`: Billing facility name (string)
- `referral_source`: Source of referral (string)
- `pos_code`: Place of service code (string)
- `class_code`: Class code (string)
- `external_id`: External ID (string)
- `parent_encounter_id`: Parent encounter ID (integer)
- `provider_id`: Provider ID (integer, defaults to current user)
- `discharge_disposition`: Discharge disposition (string)
- `referring_provider_id`: Referring provider ID (integer)
- `encounter_type_code`: Encounter type code (string)
- `encounter_type_description`: Encounter type description (string)
- `create_patient_tracker`: Boolean to create patient tracker entry (defaults to false)
- `eid`: Event ID for patient tracker (integer)

## Authentication

All API endpoints require authentication through OpenEMR's session system. Users must be logged in and have appropriate permissions.

### Required Permissions

- **Read access**: `patients` -> `demo` (read permission)
- **Write access**: `patients` -> `demo` (write permission)
- **Sensitivity access**: `sensitivities` (for encounters with sensitivity levels)

## Error Responses

**400 Bad Request:**
```json
{
  "error": "Missing required field: pid"
}
```

**401 Unauthorized:**
```json
{
  "error": "Authentication required"
}
```

**403 Forbidden:**
```json
{
  "error": "Insufficient permissions to manage patient encounters"
}
```

**404 Not Found:**
```json
{
  "error": "Encounter not found"
}
```

**500 Internal Server Error:**
```json
{
  "error": "Internal server error",
  "message": "Database connection failed"
}
``` 