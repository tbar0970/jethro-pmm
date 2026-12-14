---
title: Action plan group rows
description: How the action plan editor adds group rows without copying picker state.
---

The **add to groups** table uses `.expandable` with
`data-expand-on-change="select.group-chooser"`. This mode listens for a bubbling
`change` from the specified control rather than expanding on click or focus.
Only a selection in the last row appends a new row. Clearing a choice, opening
a picker, or editing membership status does not append one.

TBLib snapshots the server-rendered last row before its picker initializes.
The initial select value (or an empty value) means no selection. New rows come
from the snapshot, so they start with the default membership status, attendance
off, and no initialized picker state.

The form submits `groups[]`, `group_membership_statuses[]`, and
`group_mark_present[]` in row order. Keep all three controls in each row so the
values stay aligned. `Action_Plan::processForm()` skips the blank group row.
The browser regression is `tests/functional/action-plans/group-rows.spec.ts`.
