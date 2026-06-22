# Contributing

See [bakery-core CONTRIBUTING.md](../bakery-core/CONTRIBUTING.md).

Forms integrates with Bakery Core notifications when `form_notifications` is enabled for the brand.

## Headless submit secret

```php
define('BAKERY_FORMS_SUBMIT_SECRET', '...');
```

Legacy `CFB_HEADLESS_SUBMIT_SECRET` is supported via filter alias for one release cycle.
