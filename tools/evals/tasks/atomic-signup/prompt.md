Implement App\Signup::register(Writer $db, string $name, string $email): int as a public
static method. Insert the user and a sent_mails row (kind welcome) atomically. Return the new
user ID. Propagate database errors and leave neither row behind on failure. Bind input values.
