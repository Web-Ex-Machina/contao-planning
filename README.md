# Contao Planning

Online booking for [Contao](https://contao.org) 5.7: visitors book a slot with one of several
people or rooms, staff confirm or refuse, visitors move or cancel through a private link,
emails and reminders go out through Notification Center.

> Version 2 is a full rewrite. There is no upgrade path from 0.1.x; old sites stay on the 0.1.x tags.

## Requirements

- PHP 8.3+
- Contao 5.7
- terminal42/notification_center 2

## Install

```bash
composer require webexmachina/contao-planning
vendor/bin/contao-console contao:migrate
```

## Set up

1. **Planning → Resources**: add the people or rooms, link each to one or more plannings, add weekly hours.
2. **Planning → Plannings**: create a planning, its booking types, and pick the notifications.
3. Put the **Planning booking** content element on a page, and the **Planning manage** element on the page set as "manage page" in the planning.

## Cron

Reminders and expiry run with the Contao cron (hourly). With a real crontab:

```bash
vendor/bin/contao-console wem:planning:run-cron
```

## Development

Tests run in Docker (PHP 8.3 + MySQL 8):

```bash
tools/test.sh                              # phpunit
tools/test.sh vendor/bin/ecs check
tools/test.sh vendor/bin/phpstan analyse
```

Design: `docs/superpowers/specs/2026-12-29-planning-v2-design.md`.
