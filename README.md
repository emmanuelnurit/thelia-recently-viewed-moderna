# Recently Viewed Moderna

A modern Thelia module for tracking recently viewed products with localStorage persistence for guests and database synchronization for authenticated customers.

## Features

- **localStorage persistence** for guest visitors
- **Database persistence** for authenticated customers
- **Cross-device synchronization** via REST API
- **Automatic merging** of local and server data on login

## Requirements

- Thelia 2.5.0+
- PHP 8.2+

## Installation

### Via Composer

```bash
composer require thelia/recently-viewed-moderna
```

### Manual Installation

1. Copy the module to `local/modules/RecentlyViewedModerna/`
2. Activate the module in the Thelia back-office or via CLI:

```bash
php Thelia module:activate RecentlyViewedModerna
```

## API Endpoints

### Sync (POST `/api/recently-viewed/sync`)

Synchronizes localStorage items with the database for authenticated customers.

**Request:**
```json
{
  "items": [
    {"id": "1", "viewedAt": 1704825600000},
    {"id": "2", "viewedAt": 1704825700000}
  ]
}
```

**Response:**
```json
{
  "success": true,
  "items": [
    {"id": "1", "ref": "PROD1", "title": "Product 1", "image": "image.jpg", "viewedAt": 1704825600000}
  ]
}
```

### Track (POST `/api/recently-viewed/track`)

Records a product view for authenticated customers.

**Request:**
```json
{
  "product_id": 1
}
```

### List (GET `/api/recently-viewed/list`)

Returns the list of recently viewed products for authenticated customers.

## Frontend Integration

The module is designed to work with Alpine.js stores. Example:

```javascript
Alpine.store('recentlyViewed', {
  items: Alpine.$persist([]).as('moderna_recently_viewed'),

  async syncWithServer() {
    const response = await fetch('/api/recently-viewed/sync', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'include',
      body: JSON.stringify({ items: this.items })
    });
    // Handle response...
  }
});
```

## License

LGPL-3.0-or-later

## Author

Emmanuel Nurit <emmanuel@nurit.fr>
