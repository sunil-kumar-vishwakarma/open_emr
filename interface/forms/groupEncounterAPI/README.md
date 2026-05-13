# Group Encounter REST API

This REST API provides endpoints for managing group encounters in OpenEMR. It supports creating, reading, updating, and deleting group encounters with proper authentication and authorization.

## Base URL

```
/interface/forms/groupEncounterAPI/
```

## Authentication

All API endpoints require authentication through OpenEMR's session system. Users must be logged in and have appropriate permissions.

### Required Permissions

- **Read access**: `groups` -> `glog` (read permission)
- **Write access**: `groups` -> `glog` (write permission)
- **Sensitivity access**: `sensitivities` (for encounters with sensitivity levels)

## Endpoints

### 1. Create Group Encounter

**POST** `/new.php`

Creates a new group encounter.

#### Request Body

```json
{
  "group_id": 123,
  "date": "2024-01-15",
  "reason": "Weekly group therapy session",
  "onset_date": "2024-01-10",
  "sensitivity": "",
  "pc_catid": 15,
  "facility_id": 1,
  "billing_facility": "Main Facility",
  "referral_source": "Self-referral",
  "pos_code": "11",
  "counselors": [1, 2, 3],
  "create_patient_tracker": false,
  "eid": null
}
```

#### Required Fields

- `group_id`: ID of the therapy group
- `date`: Encounter date (YYYY-MM-DD format)
- `reason`: Reason for the encounter

#### Optional Fields

- `onset_date`: Onset date (YYYY-MM-DD format)
- `sensitivity`: Sensitivity level
- `pc_catid`: Post calendar category ID
- `facility_id`: Facility ID
- `billing_facility`: Billing facility name
- `referral_source`: Source of referral
- `pos_code`: Place of service code
- `counselors`: Array of counselor user IDs or comma-separated string
- `create_patient_tracker`: Boolean to create patient tracker entry
- `eid`: Event ID for patient tracker

#### Response

```json
{
  "success": true,
  "message": "Group encounter created successfully",
  "data": {
    "id": 456,
    "encounter": "202401150001",
    "group_id": 123,
    "date": "2024-01-15",
    "reason": "Weekly group therapy session",
    "facility": "Main Facility",
    "provider_id": 1,
    "counselors": "1, 2, 3"
  }
}
```

### 2. Update Group Encounter

**PUT** `/new.php`

Updates an existing group encounter.

#### Request Body

```json
{
  "id": 456,
  "group_id": 123,
  "date": "2024-01-15",
  "reason": "Updated reason for group therapy session",
  "onset_date": "2024-01-10",
  "sensitivity": "",
  "pc_catid": 15,
  "facility_id": 1,
  "billing_facility": "Main Facility",
  "referral_source": "Self-referral",
  "pos_code": "11",
  "counselors": [1, 2, 3]
}
```

#### Required Fields

- `id`: Encounter ID to update
- `group_id`: ID of the therapy group
- `date`: Encounter date (YYYY-MM-DD format)
- `reason`: Reason for the encounter

#### Response

```json
{
  "success": true,
  "message": "Group encounter updated successfully",
  "data": {
    "id": 456,
    "encounter": "202401150001",
    "group_id": 123,
    "date": "2024-01-15",
    "reason": "Updated reason for group therapy session",
    "facility": "Main Facility",
    "provider_id": 1,
    "counselors": "1, 2, 3"
  }
}
```

### 3. Get Group Encounters

**GET** `/get.php`

Retrieves group encounters with optional filtering and pagination.

#### Query Parameters

- `group_id`: Filter by group ID
- `id`: Get specific encounter by ID
- `date_from`: Filter encounters from this date (YYYY-MM-DD)
- `date_to`: Filter encounters to this date (YYYY-MM-DD)
- `limit`: Number of records to return (1-100, default: 50)
- `offset`: Number of records to skip (default: 0)

#### Examples

**Get all encounters for a group:**
```
GET /get.php?group_id=123
```

**Get specific encounter:**
```
GET /get.php?id=456
```

**Get encounters with date range and pagination:**
```
GET /get.php?group_id=123&date_from=2024-01-01&date_to=2024-01-31&limit=20&offset=0
```

#### Response (List)

```json
{
  "success": true,
  "data": [
    {
      "id": 456,
      "encounter": "202401150001",
      "group_id": 123,
      "date": "2024-01-15",
      "onset_date": "2024-01-10",
      "reason": "Weekly group therapy session",
      "facility": "Main Facility",
      "facility_id": 1,
      "billing_facility": "Main Facility",
      "sensitivity": "",
      "referral_source": "Self-referral",
      "pos_code": "11",
      "provider_id": 1,
      "provider_name": "Dr. Smith",
      "counselors": [
        {
          "id": "1",
          "name": "Dr. Smith"
        },
        {
          "id": "2",
          "name": "Dr. Johnson"
        }
      ],
      "pc_catid": 15,
      "category_name": "Group Therapy"
    }
  ],
  "pagination": {
    "total": 25,
    "limit": 20,
    "offset": 0,
    "has_more": true
  }
}
```

#### Response (Single Encounter)

```json
{
  "success": true,
  "data": {
    "id": 456,
    "encounter": "202401150001",
    "group_id": 123,
    "date": "2024-01-15",
    "onset_date": "2024-01-10",
    "reason": "Weekly group therapy session",
    "facility": "Main Facility",
    "facility_id": 1,
    "billing_facility": "Main Facility",
    "sensitivity": "",
    "referral_source": "Self-referral",
    "pos_code": "11",
    "provider_id": 1,
    "provider_name": "Dr. Smith",
    "counselors": [
      {
        "id": "1",
        "name": "Dr. Smith"
      },
      {
        "id": "2",
        "name": "Dr. Johnson"
      }
    ],
    "pc_catid": 15,
    "category_name": "Group Therapy"
  }
}
```

### 4. Delete Group Encounter

**DELETE** `/delete.php`

Deletes a group encounter and related data.

#### Query Parameters or Request Body

**Option 1 - Query Parameter:**
```
DELETE /delete.php?id=456
```

**Option 2 - JSON Body:**
```json
{
  "id": 456
}
```

#### Response

```json
{
  "success": true,
  "message": "Group encounter deleted successfully",
  "data": {
    "id": 456,
    "encounter": "202401150001",
    "group_id": 123
  }
}
```

## Error Responses

### 400 Bad Request
```json
{
  "error": "Missing required field: group_id"
}
```

### 401 Unauthorized
```json
{
  "error": "Authentication required"
}
```

### 403 Forbidden
```json
{
  "error": "Insufficient permissions to manage group encounters"
}
```

### 404 Not Found
```json
{
  "error": "Group encounter not found"
}
```

### 405 Method Not Allowed
```json
{
  "error": "Method not allowed. Only POST and PUT are supported."
}
```

### 500 Internal Server Error
```json
{
  "error": "Internal server error",
  "message": "Database connection failed"
}
```

## Usage Examples

### JavaScript/Fetch API

```javascript
// Create a new group encounter
const createEncounter = async (encounterData) => {
  const response = await fetch('/interface/forms/groupEncounterAPI/new.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
    },
    body: JSON.stringify(encounterData)
  });
  
  return await response.json();
};

// Get encounters for a group
const getEncounters = async (groupId) => {
  const response = await fetch(`/interface/forms/groupEncounterAPI/get.php?group_id=${groupId}`);
  return await response.json();
};

// Update an encounter
const updateEncounter = async (encounterData) => {
  const response = await fetch('/interface/forms/groupEncounterAPI/new.php', {
    method: 'PUT',
    headers: {
      'Content-Type': 'application/json',
    },
    body: JSON.stringify(encounterData)
  });
  
  return await response.json();
};

// Delete an encounter
const deleteEncounter = async (encounterId) => {
  const response = await fetch(`/interface/forms/groupEncounterAPI/delete.php?id=${encounterId}`, {
    method: 'DELETE'
  });
  
  return await response.json();
};
```

### cURL Examples

```bash
# Create encounter
curl -X POST http://localhost/interface/forms/groupEncounterAPI/new.php \
  -H "Content-Type: application/json" \
  -d '{
    "group_id": 123,
    "date": "2024-01-15",
    "reason": "Weekly group therapy session"
  }'

# Get encounters
curl -X GET "http://localhost/interface/forms/groupEncounterAPI/get.php?group_id=123"

# Update encounter
curl -X PUT http://localhost/interface/forms/groupEncounterAPI/new.php \
  -H "Content-Type: application/json" \
  -d '{
    "id": 456,
    "group_id": 123,
    "date": "2024-01-15",
    "reason": "Updated reason"
  }'

# Delete encounter
curl -X DELETE "http://localhost/interface/forms/groupEncounterAPI/delete.php?id=456"
```

## Notes

1. **Date Format**: All dates should be in YYYY-MM-DD format
2. **Counselors**: Can be provided as an array of user IDs or a comma-separated string
3. **Sensitivity**: Encounters with sensitivity levels require additional permissions
4. **Pagination**: The API supports pagination with limit and offset parameters
5. **Transactions**: Delete operations use database transactions for data integrity
6. **Error Handling**: All endpoints return appropriate HTTP status codes and error messages

## Security Considerations

- All endpoints require authentication
- Permission checks are performed for each operation
- Sensitivity levels are respected
- SQL injection is prevented through parameterized queries
- Input validation is performed on all data 