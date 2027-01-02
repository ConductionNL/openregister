# Who may change a report template

A report template has an optional `owner`. `shared` and `readers` only take effect once `owner` is set: a template saved without an owner is readable by every signed-in user of its organisation (and its audience, when it names one).

- The owner and administrators update and delete an owned template. Nobody else does.
- Only administrators update or delete a template without an owner, such as a bundled template like the woo annual report. A user cannot claim one by setting `owner` on it, or hide it with `shared: private`.
