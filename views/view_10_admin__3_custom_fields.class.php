<?php
class View_Admin__Custom_Fields extends View
{
	private $fields = Array();

	static function getMenuPermissionLevel()
	{
		return PERM_SYSADMIN;
	}

	function getTitle()
	{
		return 'Custom Fields';
	}

	function processView()
	{
		$fields = $GLOBALS['system']->getDBObjectData('custom_field', Array(), 'OR', 'rank');
		foreach ($fields as $id => $details) {
			$x = new Custom_Field($id);
			if (!$x->acquireLock()) {
				$this->fields = NULL;
				add_message("Somebody else is currently editing the custom fields.  Please try again later", 'error');
				return;
			}
			$this->fields[$id] = $x;
		}

		$submitted = FALSE;
		foreach ((array)array_get($_REQUEST, 'fields_delete', Array()) as $id) {
			$id = (int)$id;
			if (!isset($this->fields[$id])) continue;
			$this->fields[$id]->delete();
			unset($this->fields[$id]);
			$submitted = TRUE;
		}
		foreach (array_get($_REQUEST, 'index', Array()) as $rank => $i) {
			$prefix = 'fields_'.$i.'_';
			if (!array_key_exists($prefix.'id', $_REQUEST)) continue;
			$submitted = TRUE;
			if (empty($_REQUEST[$prefix.'id'])) {
				if (!empty($_REQUEST[$prefix.'name'])) {
					// new field
					$field = new Custom_Field();
					$field->processForm($prefix);
					$field->setValue('rank', $rank);
					$field->create();
					$field->acquireLock();
					$this->fields[$field->id] = $field;
				}
			} else {
				$fieldID = $_REQUEST[$prefix.'id'];
				if (!isset($this->fields[$fieldID])) continue;
				$this->fields[$fieldID]->processForm($prefix);
				$this->fields[$fieldID]->setValue('rank', $rank);
				$this->fields[$fieldID]->save();
			}
		}

		uasort($this->fields, function($x, $y) {
			return (int)$x->getValue('rank') <=> (int)$y->getValue('rank');
		});

		if ($submitted) {
			add_message("Custom fields updated", 'success');
		}

	}

	function printView()
	{
		if (is_null($this->fields)) return;
		?>
		<p class="text alert alert-info">
			<?php 
			echo _("When you define a custom field here, you'll then be able to enter a value for that field when editing a person record.");
			echo '<br />';
			echo _("Custom fields are useful for recording dates of birth, accreditations and medical details.");
			?>
		</p>
		<?php

		if (empty($this->fields)) {
			?>
			<p><i>No custom fields have been set up in the system yet.</i></p>
			<?php
		}
		$field = new Custom_Field();
		$this->fields['_new_'] = $field;
		?>
		<form method="post">
		<table id="custom-fields-editor" class="table table-auto-width expandable deletable valign-top">
			<thead>
				<tr>
					<th>ID</th>
					<th>Name</th>
					<th>Type</th>
					<th>Settings</th>
					<th>Parameters</th>
					<th><i class="icon-trash"></i></th>
				</tr>
			</thead>
			<tbody>
			<?php
			$i = 0;
			foreach ($this->fields as $field) {
				$prefix = 'fields_'.$i.'_';
				$class = $field->getValue('divider_before') ? 'class="divider-before"' : '';
				?>
				<tr <?php echo $class; ?>>
					<td class="cursor-move">
						<?php
						echo $field->id;
						print_hidden_field($prefix.'id', $field->id);
						print_hidden_field('index[]', $i);
						?>
					</td>
					<td class="name">
						<?php $field->printFieldInterface('heading_before', $prefix); ?>
						<?php $field->printFieldInterface('name', $prefix); ?>
					</td>
					<td>
						<?php
						if ($field->id) {
							$field->printFieldValue('type');
						} else {
							$field->printFieldInterface('type', $prefix);
						}
						?>
					</td>
					<td>
						<label class="radio">
							<?php $field->printFieldInterface('allow_multiple', $prefix); ?>
							Allow Multiple
						</label>
						<label class="radio">
							<?php $field->printFieldInterface('show_add_family', $prefix); ?>
							Show on add-family page
						</label>
					<?php
					if (empty($field->id) || $field->getValue('type') == 'text') {
						?>
						<label class="radio">
							<?php $field->printFieldInterface('searchable', $prefix); ?>
							Include in system-wide search
						</label>
						<?php
					}
					?>
						<label class="radio toggle-divider">
							<?php $field->printFieldInterface('divider_before', $prefix); ?>
							Divider Before
						</label>
						<label class="radio toggle-heading">
							<?php $field->printFieldInterface('heading_before_toggle', $prefix); ?>
							Heading Before
						</label>
						<label class="radio toggle-tooltip">
							<?php $field->printFieldInterface('tooltip_toggle', $prefix); ?>
							Tooltip
							<br />
							<?php $field->printFieldInterface('tooltip', $prefix); ?>
						</label>
						
					</td>
					<td>
						<?php 
						$field->printFieldInterface('params', $prefix);
						?>
					</td>
					<td class="center expandable-delete-cell">
						<?php
						if ($field->id) {
							?>
							<input type="checkbox" name="fields_delete[]" value="<?php echo $field->id; ?>"
								   title="Click to delete this field" />
							<?php
						}
						?>
					</td>
				</tr>
				<?php
				$i++;
			}
			?>
			</tbody>
		</table>
		<input type="submit" class="btn" value="Save" />
		</form>
		<?php
	}
}