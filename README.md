# 🚀 Laravel AutoApi — by SakshamApp

**Instantly expose your Eloquent models as a full REST API. Zero boilerplate. Two lines of code.**

[![Packagist](https://img.shields.io/packagist/v/sakshamapp/laravel-autoapi)](https://packagist.org/packages/sakshamapp/laravel-autoapi)
[![Downloads](https://img.shields.io/packagist/dt/sakshamapp/laravel-autoapi)](https://packagist.org/packages/sakshamapp/laravel-autoapi)
[![License](https://img.shields.io/packagist/l/sakshamapp/laravel-autoapi)](LICENSE)
[![Laravel](https://img.shields.io/badge/Laravel-10%20%7C%2011%20%7C%2012-red)](https://laravel.com)

---

## The Problem

Every Laravel API you build starts the same way:
- Create a controller
- Write index / show / store / update / destroy
- Register routes
- Add filtering, sorting, pagination
- Repeat for every model

**That's 50+ lines of boilerplate per model. Every. Single. Time.**

---

## The Solution

```bash
composer require sakshamapp/laravel-autoapi
```

```php
// In your AppServiceProvider or RouteServiceProvider
use Sakshamapp\AutoApi\Facades\AutoApi;

AutoApi::register([
    User::class,
    Post::class,
    Product::class,
]);
```

**That's it.** You now have a fully working REST API:

```
GET    /api/users          → paginated list
POST   /api/users          → create
GET    /api/users/{id}     → single record
PUT    /api/users/{id}     → update
DELETE /api/users/{id}     → delete

GET    /api/posts
POST   /api/posts
...and so on for every registered model
```

---

## Features

| Feature | How to use |
|---------|-----------|
| Pagination | `?page=2&per_page=20` |
| Field selection | `?fields=id,name,email` |
| Search | `?search=john` |
| Column filters | `?filter[status]=active` |
| Multi-value filter | `?filter[role]=admin,editor` |
| Sorting | `?sort=name` or `?sort=-created_at` |
| Eager loading | `?include=posts,comments` |
| Auth protection | `'auth' => true` option |
| Hidden fields | Never exposes `password`, `remember_token` |
| Soft deletes | Automatically detected |

---

## Installation

**Step 1** — Install via Composer:
```bash
composer require sakshamapp/laravel-autoapi
```

**Step 2** — (Optional) Publish the config:
```bash
php artisan vendor:publish --tag=autoapi-config
```

**Step 3** — Register your models and you're done!

---

## Usage

### Basic — Register models

```php
use Sakshamapp\AutoApi\Facades\AutoApi;

// In AppServiceProvider::boot()
AutoApi::register([
    \App\Models\User::class,
    \App\Models\Post::class,
    \App\Models\Product::class,
]);
```

### Restrict to certain actions only

```php
AutoApi::register([
    \App\Models\Post::class => ['only' => ['index', 'show']],  // read-only
    \App\Models\User::class => ['except' => ['destroy']],       // no delete
]);
```

### Add authentication (Sanctum)

```php
AutoApi::register([
    \App\Models\Order::class,
], ['auth' => true]);

// Or per-model:
AutoApi::register([
    \App\Models\Order::class => ['auth' => true],
    \App\Models\Product::class,  // public
]);
```

### Custom route prefix or name

```php
AutoApi::register([
    \App\Models\Product::class => ['as' => 'items'],  // /api/items instead of /api/products
], ['prefix' => 'v1']);  // /v1/users, /v1/posts
```

### Custom validation rules

```php
AutoApi::register([
    \App\Models\User::class => [
        'rules' => [
            'name'  => 'required|string|max:255',
            'email' => 'required|email|unique:users',
        ],
    ],
]);
```

### Control eager-loadable relationships

```php
AutoApi::register([
    \App\Models\Post::class => [
        'with' => ['author', 'comments'],  // only these can be ?include=d
    ],
]);
```

### Configure searchable, filterable, sortable columns

```php
AutoApi::register([
    \App\Models\Product::class => [
        'searchable' => ['name', 'description'],
        'filterable' => ['category', 'status', 'brand'],
        'sortable'   => ['name', 'price', 'created_at'],
    ],
]);
```

### Register via config file

In `config/autoapi.php`:

```php
'models' => [
    App\Models\User::class,
    App\Models\Post::class => ['only' => ['index', 'show']],
],
```

---

## API Response Format

### List (paginated)
```json
{
    "success": true,
    "data": [
        { "id": 1, "name": "Alice", "email": "alice@example.com" },
        { "id": 2, "name": "Bob",   "email": "bob@example.com" }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 120,
        "last_page": 8,
        "from": 1,
        "to": 15
    },
    "links": {
        "first": "http://example.com/api/users?page=1",
        "last":  "http://example.com/api/users?page=8",
        "prev":  null,
        "next":  "http://example.com/api/users?page=2"
    }
}
```

### Single record
```json
{
    "success": true,
    "data": { "id": 1, "name": "Alice", "email": "alice@example.com" }
}
```

### Error (validation)
```json
{
    "message": "The name field is required.",
    "errors": {
        "name": ["The name field is required."]
    }
}
```

---

## Query Parameters Cheatsheet

```
# Pagination
GET /api/products?page=2&per_page=20

# Field selection
GET /api/users?fields=id,name,email

# Search across all fillable fields
GET /api/users?search=john

# Filter by column value
GET /api/products?filter[status]=active
GET /api/products?filter[category]=electronics,clothing

# Sort ascending / descending (prefix - for desc)
GET /api/products?sort=price
GET /api/products?sort=-created_at

# Eager-load relationships
GET /api/posts?include=author,comments

# Combine them all!
GET /api/products?search=phone&filter[status]=active&sort=-price&include=category&fields=id,name,price&page=1&per_page=10
```

---

## Configuration Reference

```php
// config/autoapi.php
return [
    'prefix'      => 'api',          // URL prefix
    'middleware'  => ['api'],         // Default middleware
    'auth'        => false,           // Sanctum auth on all routes
    'models'      => [],              // Register models via config
    'per_page'    => 15,             // Default pagination size
    'max_per_page'=> 100,            // Maximum allowed per_page
    'default_sort'=> 'id',           // Default sort column
    'hidden'      => ['password', 'remember_token'],  // Never expose these
    'searchable'  => [],             // Global searchable columns
    'filterable'  => [],             // Global filterable columns
    'sortable'    => [],             // Global sortable columns
    'with'        => [],             // Allowed eager-load relationships
];
```

---

## Security

- `password`, `remember_token`, and other sensitive fields are **always hidden** from responses
- Eager-load relationships can be **whitelisted** to prevent data leaks
- Auth protection integrates with **Laravel Sanctum**, Passport, or any guard
- Field filters are **whitelisted** against `$fillable` — raw column injection is not possible

---

## Requirements

- PHP 8.1+
- Laravel 10, 11, or 12

---

## Contributing

Pull requests are welcome! Please see [CONTRIBUTING.md](CONTRIBUTING.md).

---

## License

MIT — free for personal and commercial use.

---

**Made with ❤️ by [SakshamApp](https://sakshamapp.com)**
