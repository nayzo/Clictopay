# Changelog

## 2.0.1

- Short, step by step README in French, with an English version in `README.en.md`. Both are included in the release ZIP.

## 2.0.0

- Replace the legacy SMT integration with the ClicToPay REST hosted payment flow for PrestaShop 1.7.8, 8 and 9.
- Verify payment server-side and reconcile missed browser returns. Store and link each payment attempt without creating duplicate orders.
- Add shop-specific configuration, an on-demand status check, encrypted merchant passwords and French translations.
- Remove the unsafe legacy callback and retire the incompatible 1.x transaction table during upgrade.
- Add offline gateway tests, containerized PrestaShop integration tests and an installable release ZIP.
