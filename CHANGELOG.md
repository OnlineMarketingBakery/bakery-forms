# Changelog

## [2.2.0] - unreleased

### Added
- Lead source with every entry: Google Ads, campaign, organic, social, other site, direct or unknown. Shown in the entries list, entry details, admin mail and CSV export
- The source is only remembered after marketing consent (Cookiebot or the WP Consent API), in the session cookie `bakery_forms_source`. Withdrawing consent removes it. Click ids, full referrer addresses and browser details are not stored
- Filters `bakery_forms_source_enabled` and `bakery_forms_source_label`

## [2.1.1] - 2026-12-31

### Fixed
- Hidden fields (such as a "Page" field) are sent along with the form again
- Restored from OMB Forms 1.0.0: branded admin mail, optional confirmation mail to the sender, entries search, unread status, pagination, bulk delete and CSV export
- Activating Bakery Forms while OMB Forms is active switches OMB Forms off instead of failing

## [2.1.0] - 2026-12-25

### Added
- Quizzes: score tests and type quizzes on top of any form, with intro screen, one question per screen, progress, lead gate (the form fields), server-side result, optional result mail to the visitor and `dataLayer` events (`quiz_start`, `quiz_gate`, `quiz_lead`)
- Quiz editor on the form screen, with two examples to start from
- Hooks `cfb_quiz_completed` and filter `cfb_quiz_rate_limit`

### Fixed
- Removed the BOM from six PHP files (caused "unexpected output" on activation)

## [2.0.0] - 2026-06-22

### Added
- `Bakery\Forms\` namespace with legacy `CFB_*` class aliases
- Integration with Bakery Core form notifications

### Changed
- Renamed from `omb-form-builder` / OMB Forms (breaking)
- Text domain: `bakery-forms`
- Submit secret filter: `bakery_forms_submit_secret`
