Add a nullable nickname (50 characters) to users with a new reversible migration and map
it on User. GET /users/{id} must return 200 JSON with exactly id and nickname, including null
for old rows, and 404 for missing users. Preserve existing data and keep email private.
