---
title: Repeatable form rows
description: Expansion, removal, and submission conventions for repeatable form rows.
---

Use `expandable` on a table to add blank rows and `deletable` to show a delete
checkbox for each row. They are independent. Use a direct `td.expandable-delete-cell`
to place the checkbox in an existing column; otherwise the form helper adds a cell.
Where rows have reorder arrows, make their cell the delete cell so the arrows
and × form one aligned column after the fields. To put the × directly after a
field instead, as on the person form, put
`expandable-delete-cell expandable-delete-cell-inline` on the field's cell.
A plain delete cell does not wrap; the `-inline` class lets the shared cell wrap
like its fields. Do not give the delete cell a percentage width: in an
auto-width table, a 1% column stretches the whole table to the container width
and pushes the × away from the row. Blank entry rows in an expandable table have
no delete checkbox, regardless of position. They remain available when other
rows are marked for deletion.

A row is blank when its inputs are empty and each select either is empty or has
no blank option. A select without a blank option is treated as a default, so a
saved value needs a blank option to count as an entry. When defaults fill other
controls, set `data-expandable-key` on the table to a selector for the controls
that make a row an entry, such as `input[name$='_first_name']` on the family
form. The row is then blank while those controls are empty. This also decides
when the table expands. In an `expandable deletable` table, a key select with a
value hides and disables its blank option: the × removes the row, so the select
does not offer a second way to blank it. Give single-dropdown rows, such as
roster assignees, report columns, and attendance cohorts, a `select` key.

New rows never copy a delete checkbox or `data-expandable-delete-protected` from
the row they were cloned from.

For a picker that commits its value after focus, use
[`data-expand-on-change`](action-plan-group-rows.md). For these tables, removal
uses the same blank-row template as expansion if a new entry row is needed.

Checking Delete on a new row removes it at once. A row is new if the browser
created it, by expansion or `insert-row-below`, or if it was blank once the
tables were set up at page load, such as the trailing entry row the user then
fills in. No server-side marking is needed, but a blank entry row must look
blank: use `data-expandable-key` where defaults fill it. Other rows the page
was loaded with are kept instead. Checking Delete disables their controls and
leaves the checkbox and values in place. Clicking the inactive row or unchecking Delete restores only the controls
disabled by that row's deletion, including when an inner row was marked before
its parent. Disabled row values are omitted from form submission. Array-valued
controls such as `tags[]` do not need special handling. For numbered inputs, retain row
identities rather than using a row count as the next index. Read the submitted
`index[]` or `*_ranking[]` list where a form supplies it; otherwise iterate the
submitted row fields. Do not stop at the first missing index.

If a saved record requires an explicit deletion flag, render a named checkbox
whose value identifies the record in the delete cell. The server must process
that flag even when the disabled row fields are absent. Mark a cell `data-expandable-delete-protected`
when its record cannot be removed. The backend must still enforce protection
and decide how to reassign dependent records before deleting an option.

Browser coverage in `tests/functional/deletable-rows/deletable-rows.spec.ts`
exercises removal by omission and removal with an explicit flag.
