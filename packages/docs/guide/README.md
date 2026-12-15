# Shirakaba guide

A task-oriented guide to building HTTP APIs and HTML pages with Shirakaba. The design reasons behind each
feature are in the [design documents](../design/README.md); a complete application is in
`examples/tasks` in the Shirakaba repository.

1. [Getting started](01-getting-started.md)
2. [Routing and handlers](02-routing-and-handlers.md)
3. [Reading request data](03-request-data.md)
4. [JSON APIs](04-json-apis.md)
5. [Forms and uploads](05-forms-and-uploads.md)
6. [Databases](06-database.md)
7. [Authentication, sessions and CSRF](07-authentication-and-sessions.md)
8. [Errors, logging and tracing](08-errors-and-observability.md)
9. [Testing](09-testing.md)
10. [OpenAPI](10-openapi.md)
11. [Deployment](11-deployment.md)
12. [Static analysis](12-static-analysis.md)
13. [Command line](13-command-line.md)
14. [Background jobs](14-background-jobs.md)
15. [Real-time events](15-real-time-events.md)
16. [Calling other servers](16-calling-other-servers.md)
17. [Rate limits](17-rate-limits.md)
18. [Sending mail](18-sending-mail.md)
19. [HTML pages](19-html-pages.md)
20. [Verification and API discovery](20-verification.md)

Examples that omit implementation with `{ ... }` or `=> ...` are pseudocode.
A trailing `(...)` on a method can be PHP first-class callable syntax.
