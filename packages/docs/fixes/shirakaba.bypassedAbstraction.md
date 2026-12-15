# shirakaba.bypassedAbstraction: Application code bypasses the framework

Repair: decision.

**A. Use what the message names: Env in the wiring for configuration, the request and its extractors for input, response values for headers and status, Session, the HTTP client, a Mailer and Database for the rest.**

**B. If this file assembles the application, add it to shirakaba.wiringPaths; if the application must use the API anyway, add it to shirakaba.allowedApis with a comment on why.**
