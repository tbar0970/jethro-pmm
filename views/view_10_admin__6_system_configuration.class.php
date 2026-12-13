<?php
class View_Admin__System_Configuration extends View {

	public function getTitle() {
		return 'System configuration';
	}

	static function getMenuPermissionLevel()
	{
		return PERM_SYSADMIN;
	}

	public function processView()
	{
		$saved = FALSE;
		foreach (Config_Manager::getSettings() as $symbol => $details) {
			if (Config_Manager::isFileOnlySetting($symbol)) continue;
			switch ($symbol) {
				case 'DEFAULT_PERMISSIONS':
					if (isset($_REQUEST['permissions'])) {
						$sm = new Staff_Member();
						$sm->processFieldInterface('permissions');
						Config_Manager::saveSetting('DEFAULT_PERMISSIONS', $sm->getValue('permissions'));
						$saved = TRUE;
					}
					break;
				case 'GROUP_MEMBERSHIP_STATUS_OPTIONS':
					$this->processGroupMembershipStatusOptions();
					break;
				case 'AGE_BRACKET_OPTIONS':
					$this->processAgeBracketOptions();
					break;
				case 'PERSON_STATUS_OPTIONS':
					$this->processPersonStatusOptions();
					break;
				case '2FA_REQUIRED_PERMS':
					$this->process2FARequiredPermsField();
					break;
                case 'BIBLE_TRANSLATION_PREFERRED':
                    $this->processBibleTranslationPreferredOptions();
                    break;
				default:
					if (isset($_REQUEST[$symbol])) {
						list($params, $value, $multi) = self::getParamsAndValue($symbol, $details);
						$val = process_widget($symbol, $params); //process_widget will handle multis
						$val = $this->prepareValueForSave($val, $details);
						Config_Manager::saveSetting($symbol, $val);
						$saved = TRUE;
					}
			}
		}
		if ($saved) {
			add_message("Configuration saved");
			redirect($_REQUEST['view']);
		}
	}

	private function _doConfigChecks()
	{
		if ((ifdef('2FA_REQUIRED_PERMS') > 0) && SMS_Sender::usesUserMobile() && strlen(ifdef('2FA_SENDER_ID')) == 0) {
			print_message("2-Factor authentication will not work until you set the 2FA_SENDER_ID setting", 'error');
		}
	}

	public function printView()
	{
		if (JETHRO_VERSION == 'DEV') {
			if (!empty($_REQUEST['dump_sql'])) {
				$installer = new Installer();
				$installer->initDB(TRUE);
				return;
			} else {
				?>
				<a class="btn" href="<?php echo build_url(Array('dump_sql' => 1)) ?>">Show init SQL</a>
				<?php
			}
		}
		$this->_doConfigChecks();
		?>
		<div class="settings-page">
			<nav id="settings-nav" class="settings-nav hidden-phone"></nav>
			<form method="post" class="settings-form">
			<div class="form-horizontal">
			<?php
			$headings = [];
			$panelsRendered = [];
			foreach (Config_Manager::getSettings() as $symbol => $details) {
				if ($details['type'] == 'hidden') continue;
				$details['note'] = str_replace('<system_url>', BASE_URL, $details['note']);
				if ($details['heading']) {
					$slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $details['heading']));
					$headings[] = ['slug' => $slug, 'label' => $details['heading']];
					echo '<hr /><h4 id="'.ents($slug).'">'.ents($details['heading']).'</h4>';
					$this->printStatusPanel($symbol, $panelsRendered);
				}
				?>
				<div class="control-group" id="<?php echo $symbol; ?>">
					<label class="control-label" for="<?php echo $symbol; ?>">
						<?php
						echo ucwords(str_replace('_', ' ', strtolower($symbol)));
						?>
					</label>
					<div class="controls">
						<?php
						if (Config_Manager::isFileOnlySetting($symbol)) {
							if (defined($symbol.'_IN_CONFIG_FILE')) {
								if (constant($symbol) && Config_Manager::isCredentialSetting($symbol)) {
									// Don't show the value here - sensitive
									print_message('This setting has been set in the system config file and cannot be changed here.', 'warning');
								} else {
									$this->printValue($symbol, $details);
									print_message('This setting has been set in the system config file and cannot be changed here.', 'warning');
								}
							} else {
								print_message('This setting can only be set in the system config file (conf.php).', 'warning');
							}
							if ($details['note']) echo '<p class="smallprint">'.ents($details['note']).'</p>';
						} elseif (defined($symbol.'_IN_CONFIG_FILE')) {
							if (Config_Manager::allowSettingInFile($symbol) && constant($symbol) && Config_Manager::isCredentialSetting($symbol)) {
								// Don't show the value here - sensitive
								print_message('This setting has been set in the system config file', 'warning');
								if ($details['note']) echo '<p class="smallprint">'.ents($details['note']).'</p>';
							} else {
								$this->printValue($symbol, $details);
								print_message('This setting has been set in the system config file. To make it editable here, remove it from the config file.', 'warning');
								if ($details['note']) echo '<p class="smallprint">'.ents($details['note']).'</p>';
							}
						} else {
							$this->printWidget($symbol, $details);
							if ($details['note']) echo '<p class="smallprint">'.ents($details['note']).'</p>';
						}
						?>
					</div>
				</div>
				<?php
			}
			?>
				<div class="control-group">
					<div class="controls">
						<input type="submit" value="Save" class="btn" />
					</div>
				</div>
			</div>
		</form>
		</div>
		<script>
		(function() {
			var headings = <?php echo json_encode($headings); ?>;
			if (!headings.length) return;
			var nav = document.getElementById('settings-nav');
			var links = {};
			headings.forEach(function(h) {
				var a = document.createElement('a');
				a.href = '#' + h.slug;
				a.textContent = h.label;
				nav.appendChild(a);
				links[h.slug] = a;
			});

			var activeEl = null;

			function setActive(slug) {
				if (activeEl === links[slug]) return;
				if (activeEl) activeEl.classList.remove('active');
				activeEl = links[slug] || null;
				if (activeEl) activeEl.classList.add('active');
			}

			function refresh() {
				var bestSlug = null;
				var bestTop = Infinity;
				var viewTop = window.scrollY + 80; // small offset so the heading itself is visible
				headings.forEach(function(h) {
					var el = document.getElementById(h.slug);
					if (!el) return;
					var top = el.getBoundingClientRect().top + window.scrollY;
					if (top <= viewTop && (viewTop - top) < bestTop) {
						bestTop = viewTop - top;
						bestSlug = h.slug;
					}
				});
				setActive(bestSlug);
			}

			// Clicking a nav link also highlights it immediately
			nav.addEventListener('click', function(e) {
				var a = e.target.closest('a');
				if (a) {
					var slug = a.getAttribute('href').slice(1);
					setActive(slug);
				}
			});

			var ticking = false;
			window.addEventListener('scroll', function() {
				if (!ticking) {
					requestAnimationFrame(function() { refresh(); ticking = false; });
					ticking = true;
				}
			});

			refresh();
		})();
		</script>
		<script>
		// Status panel AJAX loader
		(function() {
			document.querySelectorAll('.status-panel').forEach(function(panel) {
				var prefix = panel.getAttribute('data-prefix');
				if (!prefix) return;
				var xhr = new XMLHttpRequest();
				xhr.open('GET', '?call=admin_statuspanel_' + prefix);
				xhr.onload = function() {
					if (xhr.status === 200) {
						panel.innerHTML = xhr.responseText;
					} else {
						panel.innerHTML = '';
					}
				};
				xhr.onerror = function() {
					panel.innerHTML = '';
				};
				xhr.send();
			});
		})();
		</script>
		<style>
		.settings-page { display: flex; gap: 2rem; align-items: flex-start; }
		.settings-nav { position: sticky; top: 10rem; width: 14rem; flex-shrink: 0; }
		.settings-nav a { display: block; padding: 0.35rem 0.75rem; color: #555; text-decoration: none; font-size: 0.85rem; border-radius: 4px; margin-bottom: 1px; }
		.settings-nav a:hover { background: #f0f0f0; color: #333; }
		.settings-nav a.active { font-weight: 600; color: #08c; background: #e8f4fc; }
		.settings-nav a.active::before { content: ''; display: none; }
		.settings-form { flex: 1; min-width: 0; }

		.status-panel { margin: 0.5rem 0 1rem 0; }
		.status-panel .control-group { margin-bottom: 0.25rem; }
		.status-panel .control-group:last-child { margin-bottom: 0; }
		.status-panel .control-label { padding-top: 0; }
		.collapse.in.status-panel-details { border: 1px solid #e0e0e0; border-radius: 4px; padding: 0.5rem 0.75rem; }
		.status-panel p { margin: 0.15rem 0; }
		.status-panel-help { font-style: italic; color: #777; }
		.status-panel-loading { color: #999; font-style: italic; }
		</style>
		<?php
	}

	private function printStatusPanel(string $symbol, array &$panelsRendered): void
	{
		// Longest-match: progressively strip trailing _* from the symbol until a call class file is found.
		$key = strtolower($symbol);
		do {
			if (!in_array($key, $panelsRendered, true)
				&& file_exists(JETHRO_ROOT . '/calls/call_admin_statuspanel_' . $key . '.class.php')
			) {
				$panelsRendered[] = $key;
?>
				<div class="status-panel" id="status-panel-<?php echo ents($key); ?>" data-prefix="<?php echo ents($key); ?>">
				    <div class="status-panel-loading">Loading&hellip;</div>
				</div>
<?php
				return;
			}
			$pos = strrpos($key, '_');
			if ($pos !== false) {
				$key = substr($key, 0, $pos);
			}
		} while ($pos !== false);
	}

	private static function getParamsAndValue($symbol, $details)
	{
		$params = Array();
		$type = $details['type'];
		$multi = FALSE;
		if ((($x = strpos($type, '[')) !== FALSE)
			|| (($x = strpos($type, '{')) !== FALSE)
		) {
			$params['options'] = json_decode(substr($type, $x), 1);
			if (strpos($type, '[') !== FALSE) {
				$params['options'] = array_combine($params['options'], $params['options']);
			}
			$type = substr($type, 0, $x);
		}
		$params['type'] = $type;
		$value = constant($symbol);
		switch ($type) {
			case 'text_ml':
				$params['type'] = 'text';
				$params['height'] = 4;
				break;
			case 'multiselect':
				$params['allow_multiple'] = TRUE;
				$params['type'] = 'select';
				$params['height'] = 0; // expand to fit options
				$value = explode(',', $value);
				break;
			case 'multitext_cm':
				$value = explode(',', $value);
				$multi = TRUE;
				$params['type'] = 'text';
				break;
			case 'multitext_nl':
				$value = explode("\n", $value);
				$multi = TRUE;
				$params['type'] = 'text';
				break;
			case 'bool':
				$params['type'] = 'select';
				$params['options'] = Array('No', 'Yes');
				$value = (int)$value;
				break;
			case 'text':
				$params['width'] = 60;
				break;
			case 'int':
			case 'select':
			case 'email':
			case 'hidden':
				break;
			default:
				trigger_error("Unknown setting type '$type'");
				return;
		}
		return Array($params, $value, $multi);
	}

	private function prepareValueForSave($value, $details)
	{
		$type = $details['type'];
		$multi = FALSE;
		if ((($x = strpos($type, '[')) !== FALSE)
			|| (($x = strpos($type, '{')) !== FALSE)
		) {
			$type = substr($type, 0, $x);
		}
		switch ($type) {
			case 'multiselect':
				$value = implode(',', $value);
				break;
			case 'multitext_cm':
				$value = implode(',', array_remove_empties($value));
				break;
			case 'multitext_nl':
				$value = implode("\n", array_remove_empties($value));
				break;
			case 'bool':
				$value = (int)$value;
				break;
		}
		return $value;
	}

	private function printValue($symbol, $details)
	{
		list($params, $value, $multi) = self::getParamsAndValue($symbol, $details);
		if ($multi || is_array($value)) {
			echo '<ul>';
			foreach ($value as $v) {
				echo '<li>'.format_value($v, $params).'</li>';
			}
			echo '</ul>';
		} else {
			echo format_value($value, $params);
		}
	}

	private function printWidget($symbol, $details)
	{
		switch ($symbol) {
			case 'DEFAULT_PERMISSIONS':
				$sm = new Staff_Member();
				$sm->setValue('permissions', DEFAULT_PERMISSIONS);
				$sm->printFieldInterface('permissions');
				break;
			case 'AGE_BRACKET_OPTIONS':
				$this->printAgeBracketOptions();
				break;
			case 'PERSON_STATUS_OPTIONS':
				$this->printPersonStatusOptions();
				break;
			case 'GROUP_MEMBERSHIP_STATUS_OPTIONS':
				$this->printGroupMembershipStatusOptions();
				break;
			case '2FA_REQUIRED_PERMS':
				$this->print2FARequiredPermsField();
				break;

            case 'BIBLE_TRANSLATION_PREFERRED':
                $this->printBibleTranslationPreferredOptions();
                break;
			default:
				list($params, $value, $multi) = self::getParamsAndValue($symbol, $details);
				if ($multi) {
					if (count($value) == 0) $value = Array('');
					?>
					<table class="expandable deletable">
					<?php
					foreach ($value as $v) {
						?>
						<tr><td><?php print_widget($symbol.'[]', $params, $v); ?></td></tr>
						<?php
					}
					?>
					</table>
					<?php
				} else {
					print_widget($symbol, $params, $value);
				}
				break;
		}
	}

	private function print2FARequiredPermsField()
	{
		if (!SMS_Sender::canSend()) {
			SMS_Sender::setConfigPrefix ('2FA_SMS');
			if (!SMS_Sender::canSend()) {
				print_message("2 Factor auth is only available once a SMS gateway has been configured. Contact your System Administrator to set this up.", 'warning');
				return;
			}
		}
		echo '<div style="columns: 2">';
		$selected_perms = explode(',', constant('2FA_REQUIRED_PERMS'));
		$levels = $GLOBALS['user_system']->getPermissionLevels();
		print_hidden_field('2FA_REQUIRED_PERMS_SUBMITTED', 1);
		foreach ($levels as $num => $desc) {
			$checked = in_array($num, $selected_perms) ? 'checked="checked"' : '';
			?>
			<label class="checkbox">
				<input type="checkbox" name="2FA_REQUIRED_PERMS[]" value="<?php echo (int)$num; ?>" <?php echo $checked; ?>>
				<?php echo ents($desc); ?>
			</label>
			<?php
		}
		echo '</div>';
	}

	private function process2FARequiredPermsField()
	{
		if (!empty($_REQUEST['2FA_REQUIRED_PERMS_SUBMITTED'])) {
			$levels = $GLOBALS['user_system']->getPermissionLevels();
			$res = Array();
			foreach (array_get($_REQUEST, '2FA_REQUIRED_PERMS', Array()) as $perm) {
				if (isset($levels[$perm])) $res[] = $perm;
			}
			Config_Manager::saveSetting('2FA_REQUIRED_PERMS', implode(',', $res));
		}
	}

	/**
	 * Save a repeatable option editor: update or create posted rows in `{$prefix}_ranking[]` order,
	 * then delete the IDs in `{$prefix}_delete[]` unless they are in use or the last option.
	 * Deleted options' dependants are moved to the resulting default.
	 *
	 * @param string $table Option table, e.g. 'age_bracket'.
	 * @param string $prefix Form field prefix, e.g. 'age_bracket'.
	 * @param callable(int, string, int): (int|string|null) $saveRow Saves one row given its ID (0 for new),
	 *        row field prefix and rank; returns the saved ID or null if nothing was saved.
	 * @param string|null $dependentTable Table whose $dependentField references deleted options.
	 * @param string|null $dependentField Column in $dependentTable to reassign.
	 * @return void
	 * @see docs/docs/developer/reference/expandable-forms.md
	 */
	private function processOptionRows($table, $prefix, callable $saveRow, $dependentTable = null, $dependentField = null)
	{
		$db = $GLOBALS['db'];
		$isPersonStatus = ($table === 'person_status');
		$select = 'SELECT id, label, is_default'.($isPersonStatus ? ', is_archived, active' : '')
			.' FROM '.$table.' ORDER BY `rank`, id';
		$db->beginTransaction();
		try {
			// Serialize edits so two submissions cannot each delete the other's last option.
			$before = $db->queryAll($select.' FOR UPDATE', null, null, true);
			$deletions = [];
			foreach ((array)($_POST[$prefix.'_delete'] ?? []) as $id) {
				if ((is_string($id) || is_int($id)) && isset($before[$id])) $deletions[$id] = true;
			}
			$defaultRank = filter_var($_POST[$prefix.'_default_rank'] ?? null, FILTER_VALIDATE_INT);
			$preferredDefault = null;
			$rank = -1;
			foreach ((array)($_POST[$prefix.'_ranking'] ?? []) as $index) {
				$rank++;
				$index = filter_var($index, FILTER_VALIDATE_INT);
				if ($index === false || $index < 0) continue;
				$row = $prefix.'_'.$index.'_';
				if (!is_string($_POST[$row.'label'] ?? null)) continue;
				$postedId = $_POST[$row.'id'] ?? '';
				$id = ($postedId === '') ? 0 : filter_var($postedId, FILTER_VALIDATE_INT);
				if ($id === false || ($id && (!isset($before[$id]) || isset($deletions[$id])))) continue;
				$savedId = $saveRow($id, $row, $rank);
				if ($savedId && $defaultRank === $index) $preferredDefault = (int)$savedId;
			}

			$options = $db->queryAll($select, null, null, true);
			if ($isPersonStatus) {
				if ($deletions) {
					$idSet = implode(',', array_keys($deletions));
					foreach ($db->queryCol('SELECT DISTINCT status FROM _person WHERE status IN ('.$idSet.')') as $id) {
						unset($deletions[$id]);
						add_message("The person status '".$options[$id]['label']."' was not deleted because it is in use", 'error');
					}
				}
				if (!$this->retainPersonStatusFlag($options, $before, $deletions, 'is_archived', 'a status for archived persons')
					|| !$this->retainPersonStatusFlag($options, $before, $deletions, 'active', 'an active person status')) {
					return;
				}
			}

			$retained = array_diff_key($options, $deletions);
			if (!$retained && $options) {
				$id = $this->pickOptionDefault($options, null);
				unset($deletions[$id]);
				$retained[$id] = $options[$id];
				add_message('The last option could not be deleted: '.$options[$id]['label'], 'error');
			}
			if ($isPersonStatus) {
				// New people can only be assigned an active status in the person form.
				$retained = array_filter($retained, static function ($option) { return $option['active']; });
			}
			if ($retained) {
				$default = $this->pickOptionDefault($retained, $preferredDefault);
				$db->query('UPDATE '.$table.' SET is_default = (id = '.$default.')'
					.' WHERE NOT (is_default <=> (id = '.$default.'))');
				if ($deletions) {
					$idSet = implode(',', array_keys($deletions));
					if ($dependentTable !== null) {
						$db->query('UPDATE '.$dependentTable.' SET '.$dependentField.' = '.$default
							.' WHERE '.$dependentField.' IN ('.$idSet.')');
					}
					$db->query('DELETE FROM '.$table.' WHERE id IN ('.$idSet.')');
				}
			}
			$db->commit();
		} finally {
			if ($db->inTransaction()) $db->rollBack();
		}
	}

	/**
	 * @param array<int|string, array<string, mixed>> $options Options keyed by ID, with 'is_default'.
	 * @param int|null $preferred ID to use if it is among $options.
	 * @return int The preferred ID, else the current default, else the first option.
	 */
	private function pickOptionDefault(array $options, $preferred)
	{
		if ($preferred !== null && isset($options[$preferred])) return (int)$preferred;
		foreach ($options as $id => $option) {
			if ($option['is_default']) return (int)$id;
		}
		return (int)array_key_first($options);
	}

	/**
	 * Keep at least one person status with $flag set, cancelling a deletion or restoring the flag if needed.
	 *
	 * @param array<int|string, array<string, mixed>> $options Current statuses keyed by ID; updated if a flag is restored.
	 * @param array<int|string, array<string, mixed>> $before Statuses before this submission, keyed by ID.
	 * @param array<int|string, true> $deletions IDs to delete; a cancelled deletion is removed.
	 * @param string $flag 'is_archived' or 'active'.
	 * @param string $requirement User-facing description of the required status.
	 * @return bool False if no status can carry the flag and nothing should be saved.
	 */
	private function retainPersonStatusFlag(array &$options, array $before, array &$deletions, $flag, $requirement)
	{
		$replacement = null;
		foreach ($options as $id => $option) {
			if (!$option[$flag]) continue;
			if (!isset($deletions[$id])) return true;
			$replacement ??= $id;
		}
		if ($replacement !== null) {
			unset($deletions[$replacement]);
			add_message("The person status '".$options[$replacement]['label']."' was not deleted because you must have ".$requirement, 'error');
			return true;
		}
		// The previous flag may have been unticked without saving a replacement.
		foreach ($before as $id => $option) {
			if (!$option[$flag]) continue;
			$GLOBALS['db']->query('UPDATE person_status SET '.$flag.' = 1 WHERE id = '.(int)$id);
			$options[$id][$flag] = 1;
			add_message("The person status '".$options[$id]['label']."' must remain marked because you must have ".$requirement, 'error');
			return true;
		}
		add_message('Person status changes were not saved because you must have '.$requirement, 'error');
		return false;
	}

	/**
	 * Save one submitted option row through its DB_Object, refusing blank new rows and duplicate labels.
	 *
	 * @param DB_Object $option Empty instance of the option class.
	 * @param int $id Existing option ID, or 0 for a new row.
	 * @param string $row Row field prefix, e.g. 'age_bracket_3_'.
	 * @param int $rank Position among the submitted rows.
	 * @param list<string> $editableFields Fields read from the row; unchecked checkboxes become 0.
	 * @return int|null The saved option ID, or null if nothing was saved.
	 */
	private function saveModelOption(DB_Object $option, $id, $row, $rank, array $editableFields)
	{
		if ($id) $option->load($id);
		$originalLabel = $option->getValue('label');
		$option->acquireLock();
		try {
			foreach ($editableFields as $field) {
				if ($field !== 'label') $option->setValue($field, 0);
			}
			$option->processForm($row, $editableFields);
			$option->setValue('rank', $rank);
			$label = $option->getValue('label');
			if (!$id && $label === '') return null;
			if (!$id || $label !== $originalLabel) {
				$table = strtolower(get_class($option));
				$db = $GLOBALS['db'];
				if ($db->queryOne('SELECT 1 FROM '.$table.' WHERE label = '.$db->quote($label).' AND id != '.$id)) {
					add_message("Did not save ".str_replace('_', ' ', $table)." '".$label."' because there is already one with that name", 'warning');
					return null;
				}
			}
			return ($id ? $option->save() : $option->create()) ? $option->id : null;
		} finally {
			if ($id) $option->releaseLock();
		}
	}

	private function printGroupMembershipStatusOptions()
	{
		?>
		<input type="hidden" name="group_membership_statuses_submitted" value="1" />
		<table class="table table-condensed expandable deletable table-bordered table-auto-width">
			<thead>
				<tr>
					<th>ID</th>
					<th>Label</th>
					<th>Default?</th>
					<th>Re-order</th>
					<th>Delete?</th>
				</tr>
			</thead>
            <tbody class="required-noduplicates" data-noduplicates-fieldkey="membership_status">
		<?php
		$GLOBALS['system']->includeDBClass('person_group');
		list($options, $default) = Person_Group::getMembershipStatusOptionsAndDefault();
		$options[null] = '';
		$i = 0;
		foreach ($options as $id => $label) {
			?>
			<tr>
				<td>
					<?php
					if ($id) {
						echo $id;
						echo '<input type="hidden" name="membership_status_'.$i.'_id" value="'.$id.'" />';
					}
					echo '<input type="hidden" name="membership_status_ranking[]" value="'.$i.'" />';
					?>
				</td>
				<td><input type="text" name="membership_status_<?php echo $i; ?>_label" value="<?php echo ents($label); ?>" /></td>
				<td><input type="radio" name="membership_status_default_rank" value="<?php echo $i; ?>" <?php if ($id == $default) echo 'checked="checked"'; ?> /></td>
				<td>
					<img src="<?php echo BASE_URL; ?>/resources/img/arrow_up_thin_black.png" class="icon move-row-up" title="Move this role up" />
					<img src="<?php echo BASE_URL; ?>/resources/img/arrow_down_thin_black.png" class="icon move-row-down" title="Move this role down" />
				</td>
				<td class="expandable-delete-cell"<?php if ($id && count($options) <= 2) echo ' data-expandable-delete-protected'; ?>>
					<?php
					if ($id && count($options) > 2) {
						?>
						<input type="checkbox" name="membership_status_delete[]" value="<?php echo $id; ?>" aria-label="Delete <?php echo ents($label); ?>" />
						<?php
					}
					?>
				</td>

			</tr>
			<?php
			$i++;
		}
		?>
		</table>
		<?php
	}

	private function processGroupMembershipStatusOptions()
	{
		if (empty($_POST['group_membership_statuses_submitted'])) return;
		$this->processOptionRows('person_group_membership_status', 'membership_status', static function ($id, $row, $rank) {
			$db = $GLOBALS['db'];
			$label = $_POST[$row.'label'];
			if (!$id && $label === '') return null;
			$quotedLabel = $db->quote($label);
			if ($db->queryOne('SELECT 1 FROM person_group_membership_status WHERE label = '.$quotedLabel.' AND id != '.$id)) {
				add_message("Did not save group membership status option '".$label."' because there is already another option with that name", 'warning');
				return null;
			}
			if ($id) {
				$db->query('UPDATE person_group_membership_status SET label = '.$quotedLabel.', `rank` = '.$rank.' WHERE id = '.$id);
				return $id;
			}
			$db->query('INSERT INTO person_group_membership_status (label, `rank`) VALUES ('.$quotedLabel.', '.$rank.')');
			return $db->lastInsertId();
		}, 'person_group_membership', 'membership_status');
	}

	private function printAgeBracketOptions()
	{
		?>
		<input type="hidden" name="age_brackets_submitted" value="1" />
		<table class="table table-condensed expandable deletable table-bordered table-auto-width">
			<thead>
				<tr>
					<th>ID</th>
					<th>Label</th>
					<th>Is Default?</th>
					<th>Is Adult? <i class="clickable icon-question-sign icon-white" data-toggle="visible" data-target="#tooltip-agebracket-adult"></i></th>
					<th>Re-order</th>
					<th>Delete? <i class="clickable icon-question-sign icon-white" data-toggle="visible" data-target="#tooltip-agebracket-delete"></i></th>
				</tr>
			</thead>
            <tbody class="required-noduplicates" data-noduplicates-fieldkey="age_bracket">
		<?php
		$options = $GLOBALS['system']->getDBObjectData('age_bracket', Array(), 'OR', 'rank');
		$options[''] = Array('label' => '', 'is_default' => FALSE, 'is_adult' => FALSE);
		$i = 0;
		$ab = new Age_Bracket();
		foreach ($options as $id => $details) {
			$ab->populate($id, $details);
			$ab->acquireLock();
			?>
			<tr>
				<td>
					<?php
					if ($id) {
						echo $id;
						echo '<input type="hidden" name="age_bracket_'.$i.'_id" value="'.$id.'" />';
					}
					echo '<input type="hidden" name="age_bracket_ranking[]" value="'.$i.'" />';
					?>
				</td>
				<td><?php $ab->printFieldInterface('label', 'age_bracket_'.$i.'_'); ?></td>
				<td><input type="radio" name="age_bracket_default_rank" value="<?php echo $i; ?>" <?php if ($details['is_default']) echo 'checked="checked"'; ?> /></td>
				<td><?php $ab->printFieldInterface('is_adult', 'age_bracket_'.$i.'_'); ?></td>
				<td>
					<img src="<?php echo BASE_URL; ?>/resources/img/arrow_up_thin_black.png" class="icon move-row-up" title="Move this role up" />
					<img src="<?php echo BASE_URL; ?>/resources/img/arrow_down_thin_black.png" class="icon move-row-down" title="Move this role down" />
				</td>
				<td class="expandable-delete-cell"<?php if ($id && count($options) <= 2) echo ' data-expandable-delete-protected'; ?>>
					<?php
					if ($id && count($options) > 2) {
						?>
						<input type="checkbox" name="age_bracket_delete[]" value="<?php echo $id; ?>" aria-label="Delete <?php echo ents($details['label']); ?>" />
						<?php
					}
					?>
				</td>

			</tr>
			<?php
			$i++;
		}
		?>
		</table>
		<div class="help-block custom-field-tooltip" id="tooltip-agebracket-adult" style="display: none;">Persons with an age bracket marked as "adult" are used when, for example, sending an email to all the adults in a family.</div>
		<div class="help-block custom-field-tooltip" id="tooltip-agebracket-delete" style="display: none;">If you delete an age bracket, any persons with that age bracket will be set to the default age bracket</div>
		<?php
	}

	private function processAgeBracketOptions()
	{
		if (empty($_POST['age_brackets_submitted'])) return;
		$this->processOptionRows('age_bracket', 'age_bracket', function ($id, $row, $rank) {
			return $this->saveModelOption(new Age_Bracket(), $id, $row, $rank, ['label', 'is_adult']);
		}, '_person', 'age_bracketid');
	}

	private function printPersonStatusOptions()
	{
		?>
		<input type="hidden" name="person_status_submitted" value="1" />
		<table class="table table-condensed expandable deletable table-bordered table-auto-width">
			<thead>
				<tr>
					<th>ID</th>
					<th>Label</th>
					<th>Default?</th>
					<th>Indicates<br />Archived Person? <i class="clickable icon-question-sign icon-white" data-toggle="visible" data-target="#tooltip-status-archived"></i></th>
					<th>Congregation<br />required? <i class="clickable icon-question-sign icon-white" data-toggle="visible" data-target="#tooltip-status-congregation"></i></th>
					<th>In use? <i class="clickable icon-question-sign icon-white" data-toggle="visible" data-target="#tooltip-status-use"></i></th>
					<th>Re-order</th>
					<th>Delete? <i class="clickable icon-question-sign icon-white" data-toggle="visible" data-target="#tooltip-status-delete"></i></th>
				</tr>
			</thead>
			<tbody class="required-noduplicates" data-noduplicates-fieldkey="pstatus">
		<?php
		$used = array_fill_keys($GLOBALS['db']->queryCol('SELECT DISTINCT status FROM _person'), true);
		$options = $GLOBALS['system']->getDBObjectData('person_status', Array(), 'OR', 'rank');
		$options[''] = Array('label' => '', 'is_default' => FALSE, 'is_archived' => FALSE, 'require_congregation' => TRUE, 'active' => 1);
		$i = 0;
		$ab = new Person_Status();
		foreach ($options as $id => $details) {
			$ab->populate($id, $details);
			$ab->acquireLock();
			$class = (!$details['active'] ? 'class="archived"' : '');
			$protected = $id && (count($options) <= 2 || isset($used[$id]));
			?>
			<tr <?php echo $class; ?>>
				<td>
					<?php
					if ($id) {
						echo $id;
						echo '<input type="hidden" name="pstatus_'.$i.'_id" value="'.$id.'" />';
					}
					echo '<input type="hidden" name="pstatus_ranking[]" value="'.$i.'" />';
					?>
				</td>
				<td><?php $ab->printFieldInterface('label', 'pstatus_'.$i.'_'); ?></td>
				<td><input type="radio" name="pstatus_default_rank" value="<?php echo $i; ?>" <?php if ($details['is_default']) echo 'checked="checked"'; ?> /></td>
				<td class="required-checkbox-col" data-error-message="Person Status Options: You must have at least one 'archived person' status"><?php $ab->printFieldInterface('is_archived', 'pstatus_'.$i.'_'); ?></td>
				<td><?php $ab->printFieldInterface('require_congregation', 'pstatus_'.$i.'_'); ?></td>
				<td><?php $ab->printFieldInterface('active', 'pstatus_'.$i.'_'); ?></td>
				<td>
					<img src="<?php echo BASE_URL; ?>/resources/img/arrow_up_thin_black.png" class="icon move-row-up" title="Move this role up" />
					<img src="<?php echo BASE_URL; ?>/resources/img/arrow_down_thin_black.png" class="icon move-row-down" title="Move this role down" />
				</td>
				<td class="expandable-delete-cell"<?php if ($protected) echo ' data-expandable-delete-protected'; ?>>
					<?php
					if ($id && !$protected) {
						?>
						<input type="checkbox" name="pstatus_delete[]" value="<?php echo $id; ?>" aria-label="Delete <?php echo ents($details['label']); ?>" />
						<?php
					}
					?>
				</td>

			</tr>
			<?php
			$i++;
		}
		?>
		</table>

		<div class="help-block custom-field-tooltip" id="tooltip-status-archived" style="display: none;">Archived persons are omitted from most listings by default. You must have at least one archived-person status. When a family is archived, the family members will be assigned the first archived-person status.</div>
		<div class="help-block custom-field-tooltip" id="tooltip-status-congregation" style="display: none;">You can configure whether persons with a given status must be part of a congregation</div>
		<div class="help-block custom-field-tooltip" id="tooltip-status-use" style="display: none;">Disused statuses cannot be selected when adding or editing persons, but may still apply to existing person records.</div>
		<div class="help-block custom-field-tooltip" id="tooltip-status-delete" style="display: none;">You can only delete a status if it is not used by any person records.</div>

		<p class="help-inline">
			<?php
			echo _('');
			echo '<br />';
			echo _('');
			?>
		<p>
		<?php
	}

	private function processPersonStatusOptions()
	{
		if (empty($_POST['person_status_submitted'])) return;
		$this->processOptionRows('person_status', 'pstatus', function ($id, $row, $rank) {
			return $this->saveModelOption(new Person_Status(), $id, $row, $rank, ['label', 'require_congregation', 'is_archived', 'active']);
		});
	}

     private function printBibleTranslationPreferredOptions(): void
    {
		require_once JETHRO_ROOT.'/include/bibleapi.php';
		$translations = getBibleTranslations();
		$current = defined('BIBLE_TRANSLATION_PREFERRED') ? constant('BIBLE_TRANSLATION_PREFERRED') : null;
		?>
		<select name="BIBLE_TRANSLATION_PREFERRED">
			<option value="" <?php if ($current === null || $current === '') echo 'selected="selected"'; ?>>(not set)</option>
			<?php foreach ($translations as $id => $info): ?>
				<option value="<?php echo ents($id); ?>" <?php if ($id === $current) echo 'selected="selected"'; ?>>
					<?php echo ents($info['abbreviation'] . ' — ' . $info['name']); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
    }

    private function processBibleTranslationPreferredOptions(): void
    {
		if (isset($_REQUEST['BIBLE_TRANSLATION_PREFERRED'])) {
			Config_Manager::saveSetting('BIBLE_TRANSLATION_PREFERRED', $_REQUEST['BIBLE_TRANSLATION_PREFERRED']);
		}
    }

}

