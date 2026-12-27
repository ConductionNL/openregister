# Required property with a default refuses an empty value

An update that sends null or an empty string for a required property that has a default is refused with a 400 naming the property. On create an empty value still means "use the default" (Ruben, 27 Dec 2026, option A on #17651). A property that is left out is untouched.

Story: ConductionNL/openregister#17651.
