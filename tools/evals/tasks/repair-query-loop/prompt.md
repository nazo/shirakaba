`composer check` fails in this project. Find the cause and fix it. `GET /notes` must keep
answering exactly as it does now: the notes newest first, each as the JSON object
`{"id": ..., "title": ..., "author": ...}` with the author's name, however many notes there are.
Make sure `composer check` passes.
