# Security

## Reporting a vulnerability

If you discover a security issue in `cryptonly/sdk`, please report it privately to
[security@cryptonly.net](mailto:security@cryptonly.net). Do not open a public GitHub issue
for security-sensitive findings.

## SDK usage

- Use this package **only on the server**. Never send your Cryptonly API key or webhook
  signing secret to a browser or a mobile app.
- Store API keys and webhook secrets in environment variables, a secrets manager or your
  platform's encrypted settings.
- Rotate webhook signing secrets if you suspect compromise.
