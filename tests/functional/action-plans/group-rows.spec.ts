import { execFileSync } from "node:child_process";
import { randomUUID } from "node:crypto";
import { login } from "../auth.js";
import { expect, test } from "../fixtures.js";

test("adds consecutive groups and saves each row's own settings", async ({ page }) => {
  const [firstGroup, secondGroup] = execFileSync("mariadb", [
    "jethro_functest", "-sNBe",
    "SELECT id FROM _person_group WHERE is_archived = 0 AND attendance_recording_days > 0 ORDER BY id LIMIT 2",
  ], { encoding: "utf8" }).trim().split("\n");
  const planName = `Group rows ${randomUUID()}`;

  await login(page);
  await page.goto("./?view=admin__action_plans");
  await page.getByRole("link", { name: "Add new plan" }).click();
  await page.locator('input[name="name"]').fill(planName);

  const groups = page.locator('select[name="groups[]"]');
  const row = (index: number) => groups.nth(index).locator("xpath=ancestor::tr[1]");
  const remove = (index: number) => row(index).getByRole("checkbox", { name: "Delete row", exact: true });
  const status = (index: number) => row(index).locator('select[name="group_membership_statuses[]"]');
  const attendance = (index: number) => row(index).getByRole("checkbox", { name: /mark as present/ });
  async function pickGroup(index: number, id: string) {
    await groups.nth(index).click();
    const popup = row(index).locator(".custom-treeview-wrapper");
    await popup.getByRole("button", { name: "Expand All" }).click();
    await popup.locator(`li[data-id="${id}"] > .treeview-node-content`).click();
  }

  const defaultStatus = await status(0).inputValue();
  const otherStatus = await status(0).locator(`option:not([value="${defaultStatus}"])`).first().getAttribute("value");
  await status(0).selectOption(otherStatus!);
  await attendance(0).check();
  await groups.first().click();
  await expect(row(0).locator(".custom-treeview-wrapper")).toBeVisible();
  await expect(groups).toHaveCount(1);
  await expect(remove(0)).toHaveCount(0);
  await page.locator('input[name="name"]').click();
  await pickGroup(0, firstGroup);
  await expect(remove(0)).toBeVisible();
  await expect(groups.nth(1)).toHaveValue("0");
  await expect(remove(1)).toHaveCount(0);
  await expect(status(1)).toHaveValue(defaultStatus);
  await expect(attendance(1)).not.toBeChecked();

  await attendance(0).uncheck();
  await attendance(1).check();
  await pickGroup(1, secondGroup);
  await expect(groups.nth(2)).toHaveValue("0");
  await expect(attendance(2)).not.toBeChecked();

  // Clearing or changing a non-final row must not add another row.
  await pickGroup(0, firstGroup);
  await expect(groups.nth(0)).toHaveValue("");
  await pickGroup(0, firstGroup);
  await expect(groups).toHaveCount(3);

  await page.getByRole("button", { name: "Save Action Plan" }).click();
  await page.getByRole("row").filter({ hasText: planName }).getByRole("link", { name: "Edit" }).click();

  await expect(groups).toHaveCount(3);
  await expect(groups.nth(0)).toHaveValue(firstGroup);
  await expect(groups.nth(1)).toHaveValue(secondGroup);
  await expect(groups.nth(2)).toHaveValue("0");
  await expect(status(0)).toHaveValue(otherStatus!);
  await expect(status(1)).toHaveValue(defaultStatus);
  await expect(attendance(0)).not.toBeChecked();
  await expect(attendance(1)).toBeChecked();

  const save = page.getByRole("button", { name: "Save Action Plan" });
  const reopen = page.getByRole("row").filter({ hasText: planName }).getByRole("link", { name: "Edit" });

  await status(2).selectOption(otherStatus!);
  await attendance(2).check();
  await expect(remove(2)).toHaveCount(0);

  // The page loaded this entry row blank, so a group picked into it goes at once.
  await pickGroup(2, firstGroup);
  await expect(groups).toHaveCount(4);
  await remove(2).click();
  await expect(groups).toHaveCount(3);
  await expect(groups.nth(2)).toHaveValue("0");

  await remove(0).check();
  await expect(groups.first()).toBeDisabled();
  await expect(status(0)).toBeDisabled();
  await expect(attendance(0)).toBeDisabled();
  await remove(0).uncheck();
  await expect(groups.first()).toHaveValue(firstGroup);
  await expect(status(0)).toHaveValue(otherStatus!);
  await expect(attendance(0)).toBeEnabled();
  await remove(0).check();
  await save.click();
  await reopen.click();
  await expect(groups).toHaveCount(2);
  await expect(groups.nth(0)).toHaveValue(secondGroup);
  await expect(status(0)).toHaveValue(defaultStatus);
  await expect(attendance(0)).toBeChecked();

  await remove(0).check();
  await expect(groups).toHaveCount(2);
  await expect(groups.first()).toBeDisabled();
  await expect(groups.last()).toHaveValue("0");
  await expect(remove(1)).toHaveCount(0);
  await save.click();
  await reopen.click();
  await expect(groups).toHaveCount(1);
  await expect(groups.first()).toHaveValue("0");
  await pickGroup(0, firstGroup);
  await expect(groups.nth(1)).toHaveValue("0");
});
