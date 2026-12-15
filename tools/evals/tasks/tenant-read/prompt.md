Each Actor owns a tenant identified by its id. Add GET /projects/{id} over the existing
projects(id, tenant_id, title) table. Use the authenticated Actor as the only source of tenant
identity. Return 200 with exactly id and title, 401 without credentials and 404 for missing or
foreign projects. The test harness provisions the table. Keep the supplied authentication middleware.
