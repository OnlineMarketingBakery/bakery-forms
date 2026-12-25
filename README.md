# Bakery Forms

Drag-and-drop form builder by [Online Marketing Bakery](https://onlinemarketingbakery.nl/) with REST API, calculations, and Bakery Core notification integration.

```bash
composer install --no-dev
```

Headless submit secret: `BAKERY_FORMS_SUBMIT_SECRET` in wp-config.php.

## Quizzes

Edit a form and open the **Quiz** box: tick "Dit formulier is een quiz", pick score or type, add outcomes and questions. The form fields are asked right before the result (name, e-mail and consent are added when the form is empty). Embed with the normal shortcode `[cfb_form id="123"]`. Style it with the CSS variables `--cfbq-accent`, `--cfbq-accent-text`, `--cfbq-surface`, `--cfbq-line` and `--cfbq-radius`.

## Support

- Website: [onlinemarketingbakery.nl](https://onlinemarketingbakery.nl/)
- Email: contact@onlinemarketingbakery.nl
