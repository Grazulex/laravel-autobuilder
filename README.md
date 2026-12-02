# Laravel AutoBuilder

> Visual automation builder for Laravel - Create workflows with a drag-and-drop interface

> [!TIP]
> **What Laravel AutoBuilder does for you** — Let your team build automations ("when an order is paid, notify Slack and create an invoice") in a drag-and-drop editor inside your Laravel app — without a developer in the loop for every new workflow.
>
> **This package is free and maintained on my own time.** If it saves you hours, a small contribution helps me keep it going:
> [💖 GitHub Sponsors](https://github.com/sponsors/Grazulex) · [☕ Buy Me a Coffee](https://buymeacoffee.com/grazulex) · [PayPal](https://paypal.me/strauven)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/grazulex/laravel-autobuilder.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-autobuilder)
[![Total Downloads](https://img.shields.io/packagist/dt/grazulex/laravel-autobuilder.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-autobuilder)
[![License](https://img.shields.io/packagist/l/grazulex/laravel-autobuilder.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-autobuilder)

---

> **Looking for Testers & Feedback!**
>
> This is the first public release of Laravel AutoBuilder. I'm actively looking for testers and feedback from the Laravel community to help improve this package.
>
> - **Try it out** and share your experience
> - **Report bugs** via [GitHub Issues](https://github.com/Grazulex/laravel-autobuilder/issues)
> - **Suggest features** or improvements
> - **Share your flows** and use cases
>
> Your feedback is invaluable! Let's build something great together.

---

## What is Laravel AutoBuilder?

Laravel AutoBuilder is a visual automation builder inspired by Node-RED, n8n, and Zapier. It allows you to create complex automations using a **drag-and-drop interface** directly in your Laravel application.

Build workflows that react to events, make decisions, and execute actions - all without writing code.

### Key Features

- **Visual Flow Editor** - Intuitive drag-and-drop interface built with Vue Flow
- **Trigger-based Automation** - React to model events, webhooks, schedules, and more
- **Conditional Logic** - Branch flows based on field values, user roles, or custom conditions
- **Rich Action Library** - Send notifications, create models, call APIs, transform data
- **Logic Gates** - AND, OR, AtLeast gates for complex decision making
- **Flow Validation** - Check for configuration errors before activation
- **Execution History** - Debug with detailed logs and variable inspection
- **Import/Export** - Share flows between projects as JSON files
- **Sync/Async Execution** - Choose immediate or queued execution per flow

---

## Requirements

| Requirement | Version |
|-------------|---------|
| PHP | 8.4+ |
| Laravel | 12.x, 13.x |
| Node.js | 18+ (for development) |

---

## Installation

```bash
composer require grazulex/laravel-autobuilder
```

Publish assets and run migrations:

```bash
php artisan vendor:publish --tag=autobuilder-assets
php artisan vendor:publish --tag=autobuilder-migrations
php artisan migrate
```

Access the visual editor at `/autobuilder`.

---

## Quick Example

Create a flow that sends a notification when a user is created:

1. Add a **"On Model Created"** trigger for the `User` model
2. Connect it to a **"Send Notification"** action
3. Configure the notification with `{{ user.email }}` and `{{ user.name }}`
4. Activate the flow

That's it! The automation will run whenever a new user is created.

---

## Documentation

For complete documentation, visit the [Wiki](https://github.com/Grazulex/laravel-autobuilder/wiki):

- [Installation](https://github.com/Grazulex/laravel-autobuilder/wiki/Installation)
- [Getting Started](https://github.com/Grazulex/laravel-autobuilder/wiki/Getting-Started)
- [Configuration](https://github.com/Grazulex/laravel-autobuilder/wiki/Configuration)
- [Creating Bricks](https://github.com/Grazulex/laravel-autobuilder/wiki/Creating-Bricks)
- [Built-in Bricks](https://github.com/Grazulex/laravel-autobuilder/wiki/Built-in-Bricks)

---

## Built-in Bricks

### Triggers
- **OnModelCreated** - Fire when an Eloquent model is created
- **OnModelUpdated** - Fire when a model is updated
- **OnModelDeleted** - Fire when a model is deleted
- **OnWebhook** - Receive external webhook calls
- **OnSchedule** - Run on a cron schedule
- **OnLogin** / **OnLogout** - React to authentication events

### Conditions
- **FieldEquals** - Check if a field matches a value
- **FieldContains** - Check if a field contains a value
- **UserHasRole** - Check user roles (Spatie compatible)
- **TimeIsBetween** - Check if current time is in a range
- **SwitchCase** - Multi-case comparison
- **Throttle** - Rate limiting condition
- **RandomChance** - A/B testing with configurable percentage

### Actions
- **SendNotification** - Send Laravel notifications
- **CreateModel** - Create Eloquent models
- **UpdateModel** - Update existing models
- **DeleteModel** - Delete models
- **CallWebhook** - Make HTTP requests to external APIs
- **SetVariable** - Store values for use in the flow
- **LogMessage** - Write to Laravel logs
- **TransformData** - Collection transformations (pluck, filter, sort, etc.)
- **CacheAction** - Cache operations (get, put, forget)
- **SubFlow** - Execute another flow as a subroutine
- **Delay** - Pause execution
- **LoopEach** - Iterate over collections

### Gates
- **AndGate** - All inputs must be true
- **OrGate** - At least one input must be true
- **AtLeastGate** - Flexible: min count, percentage, majority, or all/any

---

## Variable Templating

Use Blade-like syntax to reference data in your flows:

```
{{ user.name }}          - Access nested values
{{ amount | upper }}     - Apply filters
{{ items | count }}      - Get collection count
```

**Available filters:** `upper`, `lower`, `ucfirst`, `json`, `date`, `datetime`, `count`, `raw`

Variables are encoded for where they end up, so data coming from a trigger (webhook body, model attributes...) cannot change the structure of what a flow sends:

- **JSON templates** (Call Webhook body, job/event/notification data, sub-flow payloads, Slack blocks, JSON variables, JSON webhook answers): a variable inside a JSON string is escaped as string content; elsewhere numbers, booleans and null are inserted as is and other values are JSON-encoded. `{{ order | json }}` inserts a JSON value.
- **HTML bodies** (HTML or Markdown emails, HTML or XML webhook answers): variables are HTML-escaped.

Use `{{ value | raw }}` to insert a trusted value without encoding.

---

## Configuration

Publish the configuration file:

```bash
php artisan vendor:publish --tag=autobuilder-config
```

Key options in `config/autobuilder.php`:

```php
return [
    'routes' => [
        'prefix' => 'autobuilder',
        'middleware' => ['web', 'auth'],
    ],
    'bricks' => [
        'paths' => [app_path('AutoBuilder/Bricks')],
        'namespace' => 'App\\AutoBuilder\\Bricks',
    ],
];
```

### Active flows cache

Triggers of active flows are registered on every HTTP request and in console processes (queue workers, artisan commands, scheduler; set `AUTOBUILDER_TRIGGERS_CONSOLE=false` to turn the console part off). The list of active flows is cached, so a normal request does not query the database for it. If the database (or the cache store) is down, or the tables are not migrated yet, AutoBuilder logs a warning and skips trigger registration for that request instead of breaking the page. In console, a flows table that is not migrated yet is skipped silently.

Queue workers read the active flows once, when they start: run `php artisan queue:restart` after a flow is activated, deactivated or edited.

```php
'cache' => [
    'enabled' => env('AUTOBUILDER_CACHE_ENABLED', true),
    'store' => env('AUTOBUILDER_CACHE_STORE'),           // null = default cache store
    'key' => env('AUTOBUILDER_CACHE_KEY', 'autobuilder:active_flows'),
    'ttl' => env('AUTOBUILDER_CACHE_TTL', 86400),         // seconds; null or 0 = until invalidated
],
```

The cache is cleared automatically when a flow is created, updated, activated, deactivated, deleted or restored through Eloquent (the builder UI, `Flow::create()`, `$flow->activate()`...). If you change flows another way (raw SQL, `Flow::query()->update()`, a database import), clear it yourself:

```bash
php artisan autobuilder:clear-cache
```

or in code: `app(\Grazulex\AutoBuilder\Trigger\ActiveFlowsCache::class)->forget();`

With several application servers, use a shared cache store (`redis`, `database`, `memcached`...) so every server sees the invalidation.

---

## Creating Custom Bricks

Create your own triggers, conditions, and actions:

```php
namespace App\AutoBuilder\Bricks;

use Grazulex\AutoBuilder\Bricks\Action;
use Grazulex\AutoBuilder\Flow\FlowContext;

class SendSlackMessage extends Action
{
    public function name(): string
    {
        return 'Send Slack Message';
    }

    public function fields(): array
    {
        return [
            Text::make('channel')->label('Channel')->required(),
            Textarea::make('message')->label('Message')->supportsVariables(),
        ];
    }

    public function handle(FlowContext $context): FlowContext
    {
        // Your logic here
        return $context;
    }
}
```

---

## Security

Anyone who can edit flows can read, change and delete any model, call any URL from your server and dispatch any job: give access to trusted users only.

Define the `access-autobuilder` gate, for example in `AppServiceProvider::boot()`:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('access-autobuilder', fn ($user) => $user->is_admin);
```

While this gate is not defined, AutoBuilder is only open to authenticated users on the `local` environment; elsewhere it answers 403, except for the user IDs listed in `authorization.super_admins`. Setting `authorization.gate` to `null` opens it to every authenticated user.

- Webhook endpoints validate signatures via `X-Webhook-Secret` header
- Custom code execution can be disabled in config

---

## Testing

```bash
composer test
```

---

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

---

## Support This Package

Laravel AutoBuilder is free, open source and maintained on my own time. If it saves you hours, here is how you can give back:

- ⭐ **Star the repository** — it helps other developers find it
- 🐦 **Share it** with your team and network
- 💖 **[Sponsor on GitHub](https://github.com/sponsors/Grazulex)**, **[buy me a coffee](https://buymeacoffee.com/grazulex)** or **[donate via PayPal](https://paypal.me/strauven)** — every contribution funds maintenance, new features and Laravel upgrades

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

---

## Author

Created by [Jean-Marc Strauven (@Grazulex)](https://github.com/Grazulex)

### About the Author

Creator of 17+ Laravel packages with 6,000+ downloads, including:
- [laravel-devtoolbox](https://github.com/Grazulex/laravel-devtoolbox) - Swiss-army CLI for Laravel
- [laravel-apiroute](https://github.com/Grazulex/laravel-apiroute) - API versioning lifecycle management
- [laravel-arc](https://github.com/Grazulex/laravel-arc) - Eloquent attribute casting

**Need help with your Laravel project?** I offer consulting services:
- Custom package development
- Code audits and optimization
- Architecture consulting

Contact: [GitHub](https://github.com/Grazulex)

---

## Contributors

Thanks to these wonderful people for their contributions:

- [@matt7ds](https://github.com/matt7ds) - Bug reports and testing
