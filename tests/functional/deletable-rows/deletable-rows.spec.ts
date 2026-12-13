import { execFileSync } from "node:child_process";
import { randomUUID } from "node:crypto";
import { login } from "../auth.js";
import { expect, test } from "../fixtures.js";

test("removes added action-plan notes at once and saved ones on save", async ({ page }) => {
  const name = `Note removal ${randomUUID()}`;
  await login(page);
  await page.goto("./?view=admin__action_plans&planid=0");
  await page.locator('input[name="name"]').fill(name);

  const editor = page.locator("table.action-plan table.deletable")
    .filter({ has: page.locator('input[name$="_subject"]') });
  const subjects = editor.locator('input[name$="_subject"]');
  const remove = editor.getByRole("checkbox", { name: "Delete row", exact: true });
  for (const [index, subject] of ["Remove first", "Keep first", "Keep later"].entries()) {
    await subjects.nth(index).fill(subject);
  }
  // The page loaded the first row blank, despite its default status and
  // assignee, so like the rows added after it, it goes at once.
  await remove.nth(0).press("Space");
  await expect(subjects).toHaveCount(3);
  await expect(subjects.nth(0)).toHaveValue("Keep first");
  await expect(subjects.nth(1)).toHaveValue("Keep later");
  await expect(remove.nth(0)).toBeFocused();
  await subjects.nth(2).fill("Added after deletion");

  const save = page.getByRole("button", { name: "Save Action Plan" });
  const reopen = page.getByRole("row").filter({ hasText: name }).getByRole("link", { name: "Edit" });
  await save.click();
  await reopen.click();
  await expect(subjects.nth(0)).toHaveValue("Keep first");
  await expect(subjects.nth(1)).toHaveValue("Keep later");
  await expect(subjects.nth(2)).toHaveValue("Added after deletion");
  await expect(subjects.nth(3)).toHaveValue("");

  // Saved rows stay, inactive, until Save so their removal can be undone.
  await remove.nth(1).press("Space");
  await expect(remove.nth(1)).toBeFocused();
  await expect(remove.nth(1)).toBeChecked();
  await expect(subjects.nth(1)).toBeVisible();
  await expect(subjects.nth(1)).toBeDisabled();
  await expect(subjects.nth(1)).toHaveValue("Keep later");
  // Click the occupied part of the inactive row, not the inert input itself.
  const disabledSubject = (await subjects.nth(1).boundingBox())!;
  await page.mouse.click(disabledSubject.x + disabledSubject.width / 2, disabledSubject.y + disabledSubject.height / 2);
  await expect(remove.nth(1)).not.toBeChecked();
  await expect(subjects.nth(1)).toBeEnabled();
  await expect(subjects.nth(1)).toHaveValue("Keep later");

  await expect(remove).toHaveCount(3);
  for (let i = 0; i < 3; i++) await remove.nth(i).check();
  await expect(subjects.last()).toHaveValue("");
  await expect(subjects.last()).toBeEnabled();
  await expect(remove).toHaveCount(3);
  await subjects.last().fill("Draft");
  await expect(remove.last()).not.toBeChecked();
  await subjects.last().clear();
  await expect(remove).toHaveCount(3);
  await save.click();
  await reopen.click();
  await expect(subjects.nth(0)).toHaveValue("");
  await expect(subjects.nth(1)).toHaveValue("");
  await expect(remove).toHaveCount(0);

  await subjects.first().fill("Draft in the first blank row");
  await expect(remove).toHaveCount(1);
  await subjects.first().clear();
  await expect(remove).toHaveCount(0);
});

test("deletes a saved note template field and retains the next one", async ({ page }) => {
  const name = `Template removal ${randomUUID()}`;
  await login(page);
  await page.goto("./?view=admin__note_templates&templateid=0");
  await page.locator('input[name="name"]').fill(name);
  await page.locator('input[name="subject"]').fill("Template subject");

  const editor = page.locator("table.deletable.reorderable").first();
  const rows = editor.locator(":scope > tbody > tr");
  const labels = rows.locator('input[name$="_label"]');
  for (const [index, label] of ["Delete saved field", "Keep saved field"].entries()) {
    const row = rows.nth(index);
    await row.locator('select[name$="_fieldtype"]').selectOption("independent");
    await row.locator('input[name$="_label"]').fill(label);
  }

  await rows.nth(1).locator('select[name$="_type"]').selectOption("select");
  const choices = rows.locator('table.select-options input[name$="option_values[]"]:visible');
  await choices.nth(0).fill("Remove choice");
  await choices.nth(1).fill("Keep choice");

  const save = page.getByRole("button", { name: "Save", exact: true });
  const reopen = page.getByRole("row").filter({ hasText: name }).getByRole("link", { name: "Edit" });
  await save.click();
  await reopen.click();
  await expect(labels.nth(0)).toHaveValue("Delete saved field");
  await expect(choices.nth(1)).toHaveValue("Keep choice");
  const deleteField = (index: number) => rows.nth(index).locator(":scope > td.expandable-delete-cell")
    .getByRole("checkbox", { name: "Delete row" });
  const deleteChoice = choices.nth(0).locator("xpath=ancestor::tr[1]").getByRole("checkbox", { name: "Delete row" });
  await deleteField(0).check();
  await expect(labels.nth(0)).toBeVisible();
  await expect(labels.nth(0)).toBeDisabled();
  await deleteField(0).uncheck();
  await expect(labels.nth(0)).toBeEnabled();
  await expect(labels.nth(0)).toHaveValue("Delete saved field");
  await deleteField(0).check();
  await deleteChoice.check();
  await deleteField(1).check();
  await expect(choices.nth(1)).toBeDisabled();
  await choices.nth(0).scrollIntoViewIfNeeded();
  const disabledChoice = (await choices.nth(0).boundingBox())!;
  await page.mouse.click(disabledChoice.x + disabledChoice.width / 2, disabledChoice.y + disabledChoice.height / 2);
  await expect(deleteField(1)).not.toBeChecked();
  await expect(deleteChoice).toBeChecked();
  await expect(choices.nth(0)).toBeDisabled();
  await expect(choices.nth(1)).toBeEnabled();
  await save.click();
  await reopen.click();
  await expect(labels.nth(0)).toHaveValue("Keep saved field");
  await expect(labels.nth(1)).toHaveValue("");
  await expect(choices.nth(0)).toHaveValue("Keep choice");
  await expect(choices.nth(1)).toHaveValue("");
});

test("saves custom-field and option deletions with their editors disabled", async ({ page }) => {
  const fieldName = `Removal ${randomUUID()}`;
  await login(page);
  await page.goto("./?view=admin__custom_fields");
  const rows = page.locator("#custom-fields-editor > tbody > tr");
  const fieldInput = await rows.last().locator('input[name$="_name"]').getAttribute("name");
  const newField = rows.filter({ has: page.locator(`input[name="${fieldInput}"]`) });
  await newField.locator(`input[name="${fieldInput}"]`).fill(fieldName);
  await newField.locator('select[name$="_type"]').selectOption("select");
  const newOptions = newField.locator('input[name$="option_values[]"]');
  await newOptions.nth(0).fill("Discarded");
  await newOptions.nth(1).fill("Retained");

  const save = page.getByRole("button", { name: "Save", exact: true });
  await save.click();
  const savedField = rows.filter({ has: page.locator(`input[value="${fieldName}"]`) });
  const options = savedField.locator('input[name$="option_values[]"]');
  await expect(options.nth(0)).toHaveValue("Discarded");
  const optionDelete = options.nth(0).locator("xpath=ancestor::tr[1]").getByRole("checkbox", { name: "Delete row" });
  await optionDelete.check();
  await expect(options.nth(0)).toBeDisabled();
  page.once("dialog", dialog => dialog.accept());
  await save.click();
  await expect(options.nth(0)).toHaveValue("Retained");

  const fieldDelete = savedField.locator(":scope > td.expandable-delete-cell").getByRole("checkbox", { name: "Delete row" });
  await fieldDelete.check();
  await expect(savedField.locator('input[name$="_name"]')).toBeDisabled();
  page.once("dialog", dialog => dialog.accept());
  await save.click();
  await expect(savedField).toHaveCount(0);
});

test("creates a family when its first member row was removed", async ({ page }) => {
  const familyName = `Deletion${randomUUID().replaceAll("-", "").slice(0, 10)}`;
  await login(page);
  await page.goto("./?view=families__add");
  await page.locator('input[name="family_name"]').fill(familyName);

  const rows = page.locator("table.deletable > tbody > tr");
  // Default gender and age bracket do not make a member row removable.
  await expect(rows.getByRole("checkbox", { name: "Delete row" })).toHaveCount(0);
  for (const [index, firstName] of ["Discarded", "Retained"].entries()) {
    const row = rows.nth(index);
    await row.locator('input[name$="_first_name"]').fill(firstName);
    await row.locator('input[name$="_last_name"]').fill(familyName);
    await row.locator('select[name$="_gender"]').selectOption("male");
    await row.locator('select[name$="_age_bracketid"]').selectOption({ label: "Adult" });
    await row.locator('select[name$="_congregationid"]').selectOption({ label: "4pm" });
    await row.locator('select[name$="_status"]').selectOption({ label: "Core" });
  }
  // The page loaded the first member row blank, so it goes at once.
  await rows.first().getByRole("checkbox", { name: "Delete row" }).click();
  await expect(rows.first().locator('input[name$="_first_name"]')).toHaveValue("Retained");
  const note = page.locator('input[name="initial_note_subject"]');
  if (await note.isVisible()) await note.fill("New family");
  await page.getByRole("button", { name: "Create Family" }).click();
  await expect(page.getByText("Family Created", { exact: true })).toBeVisible();

  const names = execFileSync("mariadb", [
    "jethro_functest", "-sNBe",
    `SELECT first_name FROM _person WHERE last_name = '${familyName}' ORDER BY id`,
  ], { encoding: "utf8" }).trim();
  expect(names).toBe("Retained");
});

test("removes a saved service component tag", async ({ page }) => {
  const title = `Tag removal ${randomUUID()}`;
  const db = (sql: string) => execFileSync("mariadb", ["jethro_functest", "-sNBe", sql], { encoding: "utf8" }).trim();
  await login(page);
  await page.goto("./?view=_add_service_component&categoryid=2");
  await page.locator('input[name="title"]').fill(title);
  const tagRow = page.locator("table.deletable > tbody > tr").first();
  await tagRow.locator('select[name="tags[]"]').selectOption("_new_");
  await tagRow.locator('input[name="new_tags[]"]').fill(`Removable ${randomUUID().slice(0, 8)}`);
  await page.locator('input[type="submit"][value="Save"]').click();
  await expect(page.getByText("New component saved")).toBeVisible();
  const id = db(`SELECT id FROM service_component WHERE title = '${title}'`);
  expect(db(`SELECT COUNT(*) FROM service_component_tagging WHERE componentid = ${id}`)).toBe("1");

  await page.goto(`./?view=_edit_service_component&service_componentid=${id}`);
  // The saved tag row must be removable, not treated as a blank entry.
  const saved = page.locator("table.deletable > tbody > tr").first();
  await saved.getByRole("checkbox", { name: "Delete row" }).check();
  await expect(saved.locator('select[name="tags[]"]')).toBeDisabled();
  await page.getByRole("button", { name: "Save", exact: true }).click();
  await expect.poll(() => db(`SELECT COUNT(*) FROM service_component_tagging WHERE componentid = ${id}`)).toBe("0");
});

test("offers no blank choice in filled dropdown rows", async ({ page }) => {
  await login(page);
  await page.goto("./?view=persons__reports&queryid=0&configure=1");
  const columns = page.locator('select[name="show_fields[]"]');
  const blank = (index: number) => columns.nth(index).locator('option[value=""]');
  const remove = (index: number) => columns.nth(index).locator("xpath=ancestor::tr[1]")
    .getByRole("checkbox", { name: "Delete row" });

  // A chosen column is removed with its X, not by blanking the dropdown.
  await expect(columns.first()).not.toHaveValue("");
  await expect(blank(0)).toBeDisabled();
  const empty = await columns.evaluateAll(selects => selects.findIndex(select => select.value === ""));
  await expect(blank(empty)).toBeEnabled();
  await expect(remove(empty)).toHaveCount(0);
  await columns.nth(empty).selectOption("p.first_name");
  await expect(blank(empty)).toBeDisabled();
  await expect(remove(empty)).toBeVisible();
});

test("does not copy deletion protection into a new row", async ({ page }) => {
  await login(page);
  await page.goto("./?view=admin__system_configuration");
  const rows = page.locator("table.deletable")
    .filter({ has: page.locator('input[name^="pstatus_"][name$="_label"]') })
    .locator(":scope > tbody > tr");
  const protectedRow = rows.filter({ has: page.locator("td[data-expandable-delete-protected]") }).first();
  const label = await protectedRow.locator('input[name$="_label"]').inputValue();
  const moved = rows.filter({ has: page.locator(`input[name$="_label"][value="${label}"]`) });
  const lastLabel = rows.last().locator('input[name$="_label"]');
  // The last row hides its move-down arrow.
  for (let i = await rows.count(); i > 0 && await lastLabel.inputValue() !== label; i--) {
    await moved.locator(".move-row-down").click();
  }
  await expect(lastLabel).toHaveValue(label);

  // Entering the last row clones it as the new entry row.
  await moved.locator('input[name$="_label"]').click();
  // Entering the added row appends another, so pin it by name.
  const addedName = await rows.last().locator('input[name$="_label"]').getAttribute("name");
  const added = rows.filter({ has: page.locator(`input[name="${addedName}"]`) });
  await expect(added.locator('input[name$="_label"]')).toHaveValue("");
  await expect(added.locator("td[data-expandable-delete-protected]")).toHaveCount(0);
  await expect(added.getByRole("checkbox", { name: "Delete row" })).toHaveCount(0);
  await added.locator('input[name$="_label"]').fill("Unsaved status");
  await expect(added.getByRole("checkbox", { name: "Delete row" })).toBeEnabled();
});
