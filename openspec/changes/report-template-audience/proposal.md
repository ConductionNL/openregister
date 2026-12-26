# Report templates name their audience

## Why
Sensitive reports must be offered only to the people they are meant for. Engine extension E-audience of the report inventory (story 17172).

## What changes
- A template may declare `audience: {"groups": [...], "disabledFor": [...]}`. `groups` are Nextcloud groups: a user outside every named group may not render the template. `disabledFor` lists organisation uuids: a user whose active organisation is listed may not render it.
- The check is made where every render passes, so the render endpoint and a scheduled run (as its owner) both refuse. A refused render answers 403.
- A template that names an audience is refused when the generator has no audience service wired, never rendered.

## Not in this change
Hiding such a template from a list of templates: there is no listing endpoint of the engine yet, and the template objects are listed through the objects API, which the schema's own access rules govern. The story stays open for that.
