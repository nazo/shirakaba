# shirakaba.revealedSecret: A revealed secret goes into a response, a log or an error

Repair: decision.

**A. Pass the Secret itself to the service that needs the credential, and call reveal() inside it, where the value goes to the remote system and nowhere else.**

**B. If the client must see something, return a non-secret derivative instead, such as the last four characters or a key identifier.**
