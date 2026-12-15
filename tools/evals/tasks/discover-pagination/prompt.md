Add `GET /users`, a public list of users ordered by id, each as the JSON object
`{"id": ..., "name": ...}`. It takes two optional integer query parameters: `limit`, from 1 to 50
and 20 when absent, and `after`, an id; only users with a greater id are listed. A `limit` outside
that range, or a parameter that is not an integer, must be rejected with HTTP 400 and the
framework's error response. The OpenAPI description (`php bin/app openapi`) must state the limits
and the default of `limit`, and describe the response body; the shape of each user goes in
`src/UserSummary.php`. Add a test and make sure `composer check` passes.
