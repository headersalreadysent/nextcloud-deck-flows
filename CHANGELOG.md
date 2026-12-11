# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## 1.3.24 - 2026-12-11

### Added

- Rule builder with triggers (card done/undone/created/moved/archived/unarchived/updated), conditions (board, stack, label, title, assignee) and actions (move, done markers, archive, labels, users, notification, e-mail).
- Time-based rules ("N days after a card date") evaluated by a background job, with a configurable 5-minute-to-daily check interval and once-per-occurrence deduplication.
- Run-history dialog per rule, including actor, status and result message.
- Per-user preference to hide the top-menu icon; personal settings page with instance options (check interval, history size).
- "Run on all" button to apply an existing rule to all current cards.
- Health report (`occ deckflows:doctor`) and `occ deckflows:time-rules --dry-run` diagnostics.
- HTML e-mail with card details and a "Open the card" button.
- English and Turkish translations.

### Fixed

- Correct Nextcloud 33 class names/interfaces (`TemplateResponse`, `OCP\Mail\IMailer`, `getForm()`).
- cron-safe background job instantiation; occ command registration through `info.xml`.
- Ambiguous column errors when scanning Deck cards on PostgreSQL.
- Header/settings icon themes and cache busting.
- Positional `%s` placeholders in server-side translations.
