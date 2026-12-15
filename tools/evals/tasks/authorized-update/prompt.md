Add POST /users/{id}/archive. Only the matching authenticated Actor may archive their
own account. Set its name to Archived and return 204. Return 401 for anonymous requests and
403 for another account, without changing data. Keep the supplied authentication middleware.
