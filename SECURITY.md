# Security policy

## Supported versions

Only the latest minor release receives security fixes.

## Reporting a vulnerability

Please do not open a public issue. Write to <hello@jschristophe.fr> with the
affected version, the relevant `calendar` configuration and the steps to
reproduce.

Release notes name the affected versions once a fix is published.

## Known advisories

| Affected | Fixed in | Problem |
|----------|----------|---------|
| 1.1.0 – 1.2.1 | 1.3.0 | `calendar.security.private` accepted configurations under which every authenticated user could read every event. See the [changelog](CHANGELOG.md). |
| 1.1.0 – 1.2.1 | 1.3.0 | The JSON API was published by the default `routing.controllers` import of a Symfony application, without importing `api.yaml`. `calendar.security`, when enabled, did apply. |
