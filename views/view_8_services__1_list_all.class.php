<?php
require_once 'include/bible_ref.class.php';
/**
 * This is the view for a single service's run sheet - navigable via services->list all.
 */
class View_Services__List_All extends View
{
	private $_start_date = NULL;
	private $_end_date = NULL;
	private $_insert_date = NULL;
	private $_congregations = Array();
	private $_cong_options = Array();
	private $_grouped_services = Array();
	private $_dummy_service = NULL;
	private $_editing = FALSE;
	private $_saved = FALSE;
	private $_have_run_sheets = FALSE;

	static function getMenuPermissionLevel()
	{
		return PERM_VIEWSERVICE;
	}

	function processView()
	{
		$cs = $GLOBALS['system']->getDBObjectData('congregation', Array('!meeting_time' => ''), 'OR', 'meeting_time');
		foreach ($cs as $id => $details) {
			$this->_cong_options[$id] = $details['name'];
		}		
		
		// Get the congregations and make sure they're in order
		if (!empty($_REQUEST['congregations'])) {
			$this->_congregations = array_keys($this->_cong_options);
			foreach ($this->_congregations as $i => $v) {
				if (!in_array($v, $_REQUEST['congregations'])) {
					unset($this->_congregations[$i]);
				}
			}
			$this->_congregations = array_values($this->_congregations); // re-index
			$_SESSION['service_congs'] = $this->_congregations;
		} else if (!empty($_SESSION['service_congs'])) {
			$this->_congregations = $_SESSION['service_congs'];
		} else {
			$this->_congregations = array_keys($GLOBALS['system']->getDBObjectData('congregation', Array('!meeting_time' => ''), 'OR', 'meeting_time'));
		}
		$this->_start_date = process_widget('start_date', Array('type' => 'date'), NULL);
		$this->_end_date = process_widget('end_date', Array('type' => 'date'), NULL);
		if (empty($this->_start_date) && empty($this->_end_date)) {
			 if (!empty($_SESSION['service_dates'])) {
				list($this->_start_date, $this->_end_date) = $_SESSION['service_dates'];
			 }
		} else {
			$_SESSION['service_dates'] = Array($this->_start_date, $this->_end_date);
		}
		if (empty($this->_start_date)) $this->_start_date = date('Y-m-d');
		if (empty($this->_end_date)) $this->_end_date = date('Y-m-d', strtotime('+2 months'));

		$GLOBALS['system']->includeDBClass('service');
		$this->_dummy_service = new Service();

		$this->_loadServices();

		$this->_editing = !empty($_REQUEST['editing']) && $GLOBALS['user_system']->havePerm(PERM_BULKSERVICE);

		if ($this->_editing) {
			foreach ($this->_congregations as $id) {
				$cong = $GLOBALS['system']->getDBObject('congregation', $id);
				if (!$cong->haveLock('services') && !($cong->canAcquireLock('services') && $cong->acquireLock('services'))) {
					$this->_failed_congs[] = $id;
					unset($this->_congregations[$id]);
				}
			}
		}

		if (!empty($_REQUEST['program_submitted'])
			&& $GLOBALS['user_system']->havePerm(PERM_BULKSERVICE)
		) {
			$this->_handleProgramSave();
		}

		if (!$this->_editing) {
			foreach ($this->_congregations as $id) {
				$cong = $GLOBALS['system']->getDBObject('congregation', $id);
				$cong->releaseLock('services');
			}
		}

	}

	private function _loadServices()
	{
		$this->_grouped_services = Array();
		if ($this->_congregations && $this->_start_date && $this->_end_date) {
			// Get the relevant services and group by date
			$params = Array(
						'congregationid' => $this->_congregations,
						'>date'			 => date('Y-m-d', strtotime($this->_start_date.'-1 day')),
						'<date'			 => date('Y-m-d', strtotime($this->_end_date.'+1 day')),
					  );
			$services = $GLOBALS['system']->getDBObjectData('service', $params, 'AND', 'date', TRUE);
			foreach ($services as $id => $details) {
				$details['id'] = $id;
				$this->_grouped_services[$details['date']][$details['congregationid']] = $details;
				if ($details['has_items']) $this->_have_run_sheets = TRUE;
			}
		}
	}

	private function _handleProgramSave()
	{
		// Design: date changes are handled in two phases so that swaps and any other
		// permutation of moves resolve without conflict, and without needing to know
		// about other rows' moves in advance.
		//
		// Phase 1 (save loop): every service whose date is changing is moved to a
		//   unique far-future temp date (2999-01-xx) and written to the DB immediately.
		//   Writing to temp dates avoids uniqueness constraint violations: if two services
		//   are swapping dates, writing either one directly to its target would clash with
		//   the other service still sitting there. Temp dates sidestep this by vacating
		//   all original slots before any service occupies a new one.
		//
		// Phase 2 (resolution loop): each service is moved from its temp date to its
		//   intended final date. A clash at this point means a genuinely non-moving
		//   service occupies the target, which is a real conflict; the service is
		//   returned to its original date and an error is shown.
		//
		// Example — swapping 2026-04-05 ↔ 2026-04-12:
		//   Phase 1: Apr 5 service  → 2999-01-01  (Apr 5  slot now free)
		//            Apr 12 service → 2999-01-02  (Apr 12 slot now free)
		//   Phase 2: 2999-01-01    → 2026-04-12  (no clash: Apr 12 freed in phase 1)
		//            2999-01-02    → 2026-04-05  (no clash: Apr 5  freed in phase 1)

		$dummy = new Service();
		// $temp_moves[temp_date][congid] = ['original' => original_date, 'target' => target_date]
		// 'original' is retained so the service can be restored if phase 2 finds a conflict.
		$temp_moves = Array();
		$temp_counter = 0;

		// Phase 1: save form fields and park date-changing services at temp dates.
		foreach ($this->_grouped_services as $date => $date_services) {
			// row_date[$date] is the editable date widget submitted for this row.
			// Example: row_date[2026-04-05] = '2026-04-12'
			$new_date = process_widget('row_date['.$date.']', Array('type' => 'date')) ?: $date;

			foreach ($this->_congregations as $congid) {
				if (isset($date_services[$congid])) {
					// update the existing service
					$id = $date_services[$congid]['id'];
					$dummy->populate($id, $date_services[$congid]);
					if ($dummy->acquireLock()) {
						if ($new_date !== $date) {
							// Park at a unique temp date; record original and target for phase 2.
							// Example: Apr 5 service → 2999-01-01
							$temp = sprintf('2999-%02d-%02d', 1, ++$temp_counter);
							$dummy->setValue('date', $temp);
							$temp_moves[$temp][$congid] = Array('original' => $date, 'target' => $new_date);
						}
						$this->_processServiceCell($congid, $date, $dummy);
						$dummy->save();
						$dummy->releaseLock();
					} else {
						trigger_error("Could not acquire lock on individual service for $congid on $date - didn't save");
					}
				} else if (!empty($_POST['topic_title'][$congid][$date]) || !empty($_POST['format_title'][$congid][$date]) || !empty($_POST['bible_refs'][$congid][$date][0])) {
					// create a new service
					$service = new Service();
					$service->setValue('date', $date);
					$service->setValue('congregationid', $congid);
					$this->_processServiceCell($congid, $date, $service);

					if (!$service->create()) {
						add_message('New '.$service->toString().' could not be created', 'error');
					}
				}
			}
		}

		// Phase 2: move each service from its temp date to its final destination.
		// All original slots have been freed in phase 1, so swaps resolve automatically.
		// Example: 2999-01-01 → 2026-04-12  (free: Apr 12 moved to 2999-01-02 in phase 1)
		//          2999-01-02 → 2026-04-05  (free: Apr 5  moved to 2999-01-01 in phase 1)
		foreach ($temp_moves as $temp => $cong_map) {
			foreach ($cong_map as $congid => $move) {
				$services = $GLOBALS['system']->getDBObjectData('service', Array('date' => $temp, 'congregationid' => $congid), 'AND');
				foreach ($services as $id => $details) {
					$svc = $GLOBALS['system']->getDBObject('service', $id);
					if ($svc && $svc->acquireLock()) {
						// A clash here means a non-moving service occupies the target — a genuine conflict.
						// Example: a third service permanently on 2026-04-12 that isn't being moved.
						$clashes = $GLOBALS['system']->getDBObjectData('service', Array('date' => $move['target'], 'congregationid' => $congid), 'AND');
						if ($clashes) {
							add_message('Cannot move '.format_date($move['original']).' service to '.format_date($move['target']).' — a service already exists then for that congregation', 'error');
							$svc->setValue('date', $move['original']); // restore to original date
						} else {
							$svc->setValue('date', $move['target']);
						}
						$svc->save();
						$svc->releaseLock();
					}
				}
			}
		}

		// Add services on new dates
		$i = 0;
		while (isset($_POST['new_service_date_d'][$i])) {
			foreach ($this->_congregations as $congid) {
				if (!empty($_POST['topic_title'][$congid]['new_'.$i]) || !empty($_POST['format_title'][$congid]['new_'.$i]) || !empty($_POST['bible_refs'][$congid]['new_'.$i][0]) ||
				!empty($_POST['bible_refs'][$congid]['new_'.$i][1])) {
					// we need to create a service here
					$service = new Service();
					$service->setValue('date', process_widget('new_service_date['.$i.']', Array('type' => 'date')));
					$service->setValue('congregationid', $congid);
					$this->_processServiceCell($congid, 'new_'.$i, $service);
					if (!$service->create()) {
						add_message('New '.$service->toString().' could not be created', 'error');
					}
				}
			}
			$i++;
		}

		$continue_editing = FALSE;

		// Process the "delete" commands if necessary
		if (!empty($_POST['delete_single'])) {
			$service = $GLOBALS['system']->getDBOBject('service', (int)$_POST['delete_single']);
			if ($service) {
				$service->delete();
				if (!empty($_POST['shift_after_delete'])) {
					Service::shiftServices(Array($service->getValue('congregationid')), $service->getValue('date'), '-7');
					$continue_editing = TRUE;
				}
			}
		}
		if (!empty($_POST['delete_all_date'])) {
			$services = $GLOBALS['system']->getDBObjectData('service', Array('date' => $_POST['delete_all_date'], 'congregationid' => $this->_congregations), 'AND', 'date', TRUE);
			$dummy = new Service();
			foreach ($services as $id => $details) {
				$dummy->populate($id, $details);
				$dummy->delete();
				$continue_editing = TRUE;
			}
			if (!empty($_POST['shift_after_delete'])) {
				Service::shiftServices($this->_congregations, $_POST['delete_all_date'], '-7');
				$continue_editing = TRUE;
			}
		}

		// Process the "insert" commands if necessary
		if (!empty($_POST['insert_service_trigger']) && !empty($_POST['insert_service_congregationids'])) {
			$insert_congs = Array();
			foreach ($_POST['insert_service_congregationids'] as $cid) $insert_congs[] = (int)$cid;
			$this->_insert_date = process_widget('insert_service_date', Array('type' => 'date'));
			if ($this->_insert_date) {
				$continue_editing = TRUE;
				if (!empty($_POST['insert_service_shift_enable']) && ($_POST['insert_service_shift_days'] > 0)) {
					Service::shiftServices($insert_congs, $this->_insert_date, (int)$_POST['insert_service_shift_days']);
				} else {
					$clashes = $GLOBALS['system']->getDBObjectData('service', Array('date' => $this->_insert_date, '(congregationid' => $insert_congs), 'AND');
					if ($clashes) {
						add_message("Cannot insert new service on ".format_date($this->_insert_date).' - there is already a service on that date', 'error');
						$this->_insert_date = NULL;
					}
				}
			}
		}

		if (!$continue_editing) {
			foreach ($this->_congregations as $id) {
				$cong = $GLOBALS['system']->getDBObject('congregation', $id);
				$cong->releaseLock('services');
			}

			add_message("Services saved");
			redirect($_REQUEST['view'], Array('editing' => NULL));
		}

		$this->_loadServices();
	}

	function _processServiceCell($congid, $date, $service)
	{
		if (!isset($_POST['topic_title'][$congid][$date])) return;
		$service->setValue('topic_title', $_POST['topic_title'][$congid][$date]);
		$service->setValue('format_title', $_POST['format_title'][$congid][$date]);
		$service->setValue('notes', $_POST['notes'][$congid][$date]);
		$service->clearReadings();

		foreach ($_POST['bible_refs'][$congid][$date] as $i => $bible_ref) {
			$bible_ref = trim($bible_ref);
			if (!empty($bible_ref)) {
				$br = new Bible_Ref($bible_ref);
				if (!$br->isValid()) {
					add_message('Invalid bible reference - "'.$bible_ref.'"', 'error');
					continue;
				}
				$to_read = $_POST['bible_to_read'][$congid][$date][$i];
				$to_preach = $_POST['bible_to_preach'][$congid][$date][$i];
				$service->addReading($bible_ref, $to_read, $to_preach);
			}
		}
	}

	function getTitle()
	{
		return ($this->_editing ? 'Edit Service Schedule' : 'Service Schedule');
	}


	function printView()
	{
		if (!empty($this->_failed_congs)) {
			if (empty($_REQUEST['program_submitted'])) {
				if (empty($this->_congregations)) {
					print_message('Services for the selected congregations cannot be edited currently because another user has the lock.  Wait for them to finish and then try again', 'failure');
				} else {
					print_message('Another user is currently editing services for congregation(s)   #'.implode(', #', $this->_failed_congs).'.  To edit services for those congregations, wait for the other user to finish and then try again');
				}
			} else {
				print_message('ERROR: Could not save details for congregations "'.implode(', ', $this->_failed_congs).'" because the lock had expired and could not be re-acquired', 'failure');
			}
		}
		if ($this->_saved) {
			print_message('Services saved', 'success');
		}


		$this->_printParamsForm();

		if ($this->_editing) {
			$this->_printServiceProgramEditor();
		} else {
			$this->_printServiceProgram();
		}
	}

	function _printServiceProgram()
	{
		require_once dirname(__FILE__).'/view_0_generate_service_documents.class.php';
		if (empty($this->_congregations)) return;
		if (empty($this->_grouped_services)) {
			?>
			<p class="text alert alert-info">
				<?php echo _('No services have been saved in the specified time period.  Click the "edit" button above to create some services.'); ?>
			</p>
			<?php
			return;
		}

		$message = '';
		if ($GLOBALS['user_system']->havePerm(PERM_EDITSERVICE)) {
			$message .= _('Click a service below to edit its run sheet');
		} else if ($this->_have_run_sheets)  {
			$message .= _('Click a service below to view its run sheet');
		}
		if ($GLOBALS['user_system']->havePerm(PERM_BULKSERVICE)) {
			$message .= ', '._('or click the "Edit Schedule" button to edit the service details below.');
		}
		if ($message && empty($_POST)) {
			?>
			<div class="text alert alert-info">
				<?php echo ents($message); ?>
			</div>
			<?php
		}
		
		?>
		<table class="table roster service-program table-hover">
			<thead>
				<tr>
					<th>Date</th>
				<?php
				foreach ($this->_congregations as $congid) {
					$cong = $GLOBALS['system']->getDBObject('congregation', (int)$congid);
					?>
					<th><?php echo ents($cong->getValue('name')); ?></th>
					<?php
				}
				?>
					<th>&nbsp</th>
				</tr>
			</thead>
			<tbody>
				<?php
				if (empty($this->_grouped_services)) {
					$last_date = date('Y-m-d', strtotime($this->_start_date.' -8 days'));
				} else {
					$last_date = key(array_reverse($this->_grouped_services));
				}
				$last_cong = count($this->_congregations) -1;
				foreach ($this->_grouped_services as $date => $services) {
					?>
					<tr<?php if ($date <= date('Y-m-d', strtotime('+6 days'))) echo ' class="roster-next"'; ?>>
						<th class="roster-date"><?php echo date('j M y', strtotime($date)); ?></th>
					<?php
					foreach ($this->_congregations as $i => $congid) {
						?>
						<td class="service-details">
							<?php $this->_printServiceViewCell($congid, $date, array_get($services, $congid, Array())); ?>
						</td>
						<?php
					}
					?>
						<td>
							<span class="dropdown">
							<a class="dropdown-toggle" data-toggle="dropdown" href="#"><i class="icon-chevron-down"></i></a>
							<ul class="dropdown-menu pull-right" role="menu">
								<li>
								<?php
								$printed = FALSE;
								foreach (Array('populate', 'expand') as $op) {
									$templates = View__Generate_Service_Documents::getTemplates($op);
									foreach ($templates as $filename => $fullpath) {
										$url = build_url(Array(
											'view'  => '_generate_service_documents',
											'date'  => $date,
											'action'    => $op,
											'filename' => $filename,
										));
										?>
										<a href="<?php echo $url; ?>"><?php echo ucfirst($op).' '.$filename; ?></a>
										<?php
										$printed = TRUE;
									}
								}
								if (!$printed) {
									?>
									<a href="?view=documents"><?php echo _("Add some templates to expand or populate"); ?></a>
									<?php
								}
								?>
								</li>
							</ul>
							</span>
						</td>

						</td>
					</tr>
					<?php
				}
				?>
			</tbody>
		</table>
		<?php
	}

	function _formatBible($raw, $linked=FALSE)
	{
		if ($raw) {
			$br = new Bible_Ref($raw);
			return $linked ? $br->getLinkedShortString() : $br->toShortString();
		}
		return '';
	}

	function _printParamsForm()
	{
		if (empty($this->_cong_options)) {
			print_message("Before editing services, you must go to the Admin > Congregations page and enable services for some of your congregations.", 'failure');
			return;
		}
		?>
		<form method="get" class="well well-small form-horizontal">
		<input type="hidden" name="view" value="<?php echo ents($_REQUEST['view']); ?>" />
		<table>
			<tr>
				<td rowspan="3" class="nowrap" style="padding-right: 2ex; padding-left: 1ex;">
					<b>For congregations</b><br />
					<?php

					foreach ($this->_cong_options as $id => $name) {
						?>
						<label class="checkbox">
							<input type="checkbox" name="congregations[]" 
								<?php if (in_array($id, $this->_congregations)) echo 'checked="checked" '; ?>
								value="<?php echo $id; ?>" id="congregations_<?php echo $id; ?>" />
							<?php echo ents($name); ?>
						</label>
						<?php
					}
					?>
				</td>
				<td><b>From</b>&nbsp;</td>
				<td class="nowrap"><?php print_widget('start_date', Array('type' => 'date'), $this->_start_date); ?></td>
			</tr>
			<tr>
				<td><b>To</b></td>
				<td class="nowrap">
					<?php print_widget('end_date', Array('type' => 'date'), $this->_end_date); ?>
					&nbsp;
					<input type="submit" class="btn" value="View Schedule" />
				<?php
				if ($GLOBALS['user_system']->havePerm(PERM_BULKSERVICE)) {
					?>
					<input type="submit" name="editing" class="btn" value="Edit Schedule" />
					<?php
				}
				if ($this->_editing) {
					?>
					&nbsp; <small class="clickable" id="populate-services">Bulk populate</small>
					<?php
				}
				?>
				</td>
			</tr>
		</table>
		</form>
		<?php
	}

	function _printServiceViewCell($congid, $date, $data)
	{
		if (empty($data)) return;
		if ($data['has_items']) {
			?>
			<a class="take-parent-click pull-right" title="View service run sheet" href="?view=services&date=<?php echo $date; ?>&congregationid=<?php echo $congid; ?>"><i class="icon-list"></i></a>
			<?php
		} else if ($GLOBALS['user_system']->havePerm(PERM_EDITSERVICE)) {
			?>
			<a class="take-parent-click pull-right" title="Create service run sheet" href="?view=services&editing=1&date=<?php echo $date; ?>&congregationid=<?php echo $congid; ?>"><i class="icon-plus-sign"></i></a>
			<?php
		}
		$this->_dummy_service->populate($data['id'], $data);
		$this->_dummy_service->printFieldValue('summary_nolinks');

	}


	function _printServiceProgramEditor()
	{
		if ($this->_saved) return; // just saved, have released locks
		if (empty($_REQUEST['congregations'])) return;

		?>
		<p class="text alert alert-info">
			<?php echo _("Use the fields below to enter a topic, format and/or Bible readings for each service. <br />For each Bible reading, use the checkboxes to indicate if it is to be read, to be preached on, or both."); ?>
		</p>
		<form method="post" class="warn-unsaved" data-lock-length="<?php echo DB_Object::getLockLength(); ?>">
		<input type="hidden" name="program_submitted" value="1" />
		<!-- the following hidden fields preserve the value of an image input whose click
		     is intercepted by a confirm-shift popup -->
		<input type="hidden" name="delete_single" value="" id="delete_single" />
		<input type="hidden" name="delete_all_date" value="" id="delete_all_date" />

		<table id="service-program-editor" class="table roster service-program table-auto-width" style="table-layout: fixed">

			<thead>
				<tr>
					<th>Date</th>
				<?php
				foreach ($this->_congregations as $congid) {
					$cong = $GLOBALS['system']->getDBObject('congregation', (int)$congid);
					?>
					<th colspan="3"><?php echo ents($cong->getValue('name')); ?></th>
					<?php
				}
				?>
				</tr>
			</thead>
			<tbody>
			<?php
			// Print rows for existing services
			$first_date = $this->_grouped_services ? key($this->_grouped_services) : NULL;
			$last_date = $first_date ?: date('Y-m-d', strtotime($this->_start_date.' -8 days'));
			$last_cong = count($this->_congregations) -1;
			$this_sunday = date('Y-m-d', strtotime('Sunday'));
			$new_service_i = 0;
			// Handle insert date that falls before all existing services
			if ($this->_insert_date && $first_date && $this->_insert_date < $first_date) {
				$this->_printNewServiceRow($new_service_i++, $this->_insert_date);
			}
			foreach ($this->_grouped_services as $date => $services) {
				// first, print a blank one if necessary
				if (($this->_insert_date) && ($last_date < $this->_insert_date) && ($this->_insert_date < $date)) {
					// They have explicitly asked for a new service on a certain date
					$this->_printNewServiceRow($new_service_i++, $this->_insert_date);
				} else {					
					$last_date_plus_week = date('Y-m-d', strtotime($last_date.' +1 week'));
					while ($last_date_plus_week < $date) {
						// it's been more than a week since the last service
						// so print a blank one in between
						$this->_printNewServiceRow($new_service_i++, $last_date_plus_week);
						$last_date_plus_week = date('Y-m-d', strtotime($last_date_plus_week.' +1 week'));
					}
				}

				// Now print the service we actually have
				$row_classes = 'existing-service-row' . ($date == $this_sunday ? ' hovered' : '');
				?>
				<tr class="insert-space">
					<td>
						<button type="button" data-insert-date="<?php echo $date; ?>" title="Insert new services here"></button>
					</td>
				<?php
				foreach ($this->_congregations as $congid) {
					?>
					<td colspan="3">
						<button type="button" data-insert-congregation="<?php echo $congid; ?>" data-insert-date="<?php echo $date; ?>" title="Insert new service here"></button>
					</td>
					<?php
				}
				?>
				</tr>

				<tr class="<?php echo $row_classes; ?>">
					<td class="service-date">
						<!-- Static display; hidden when the date widget is open -->
						<span class="drag-handle" title="Drag to reorder">&#8286;</span>
						<span class="service-date-display">
							<strong><?php echo date('j M y', strtotime($date)); ?></strong>
						</span>
						<!-- Editable date widget; hidden by default, toggled open by the pencil button.
							 Keyed by original date so the save handler can match it to the right row. -->
						<span class="service-date-widget" style="display:none">
							<?php print_widget('row_date['.$date.']', Array('type' => 'date', 'month_format' => 'M'), $date); ?>
						</span>
						<!-- Pencil icon (✎); clicking toggles between display and edit mode (see jethro.js) -->
						<button type="button" class="service-date-edit-toggle" title="Edit date">&#9998;</button>
						<br />
						<button type="button" name="delete_all_date" value="<?php echo $date; ?>" class="confirm-shift" title="Delete all services on this date">
							<img src="<?php echo BASE_URL; ?>/resources/img/cross_red.png" />
						</button>
					</td>
					<?php
				foreach ($this->_congregations as $i => $congid) {
					$service_data = array_get($services, $congid, Array());
					$service_id = array_get($service_data, 'id', NULL);
					?>
					<td class="left-tools">
						<?php if ($i != 0) echo '<img src="'.BASE_URL.'/resources/img/arrow_left_heavy_blue.png" class="clickable copy-left" title="Click to copy this service\'s details to the previous congregation" />'; ?>
					</td>
					<td class="service">
						<?php $this->_printServiceEditCell($congid, $date, $service_data); ?>
					</td>
					<td class="right-tools">
						<?php
						if ($i != $last_cong) {
							echo '<img src="'.BASE_URL.'/resources/img/arrow_right_heavy_blue.png" class="clickable copy-right" title="Click to copy this service\'s details to the next congregation" />';
						}
						if (isset($services[$congid])) {
							?>

							<button type="button" name="delete_single" value="<?php echo $services[$congid]['id']; ?>"  class="delete-single confirm-shift" title="Delete this service">
								<img src="<?php echo BASE_URL; ?>/resources/img/cross_red.png">
							</button>

<?php
						}
						?>
					</td>
					<?php
				}
				?>
				</tr>
				<?php
				$last_date = $date;
			}

			// Print rows for new services
			$running_date = date('Y-m-d', strtotime('Sunday', strtotime($last_date.' +1 week')));
			while ($running_date < $this->_end_date) {
				$this->_printNewServiceRow($new_service_i, $running_date);
				$running_date = date('Y-m-d', strtotime($running_date.' +1 week'));
				$new_service_i++;
			}
			?>
			</tbody>
		</table>
		<input type="submit" class="btn" value="Save" accesskey="s" />

		<div id="shift-confirm-popup" class="modal hide" role="dialog" aria-hidden="true">
			<div class="modal-header">
				<h4>Delete service</h4>
			</div>
			<div class="modal-body">
				After deleting, would you like to move the following services up a week to close the gap?
			</div>
			<div class="modal-footer">
				<input type="submit" class="btn" name="shift_after_delete" value="Yes" />
				<input type="submit" class="btn" value="No" />
				<input type="button" class="btn" value="Cancel" data-dismiss="modal" aria-hidden="true" />
			</div>
		</div>
		
		<div id="insert-confirm-popup" class="modal hide" role="dialog" aria-hidden="true">
			<div class="modal-header">
				<h4>Insert service(s)</h4>
			</div>
			<div class="modal-body">
				<table>
					<tr>
						<td>Insert a new service on&nbsp;</td>
						<td><?php print_widget('insert_service_date', Array('type' => 'date'), ''); ?></td>
					</tr>
					<tr>
						<td>for congregations</td>
						<td id="insert-congs">
							<?php
							print_widget(
									"insert_service_congregationids", 
									Array('type' => 'select', 'allow_multiple' => true, 'options' => $this->_cong_options),
									$this->_congregations
							);
							?>
						</td>
					<tr>
						<td colspan="2">
							<label class="checkbox inline">
								<input type="checkbox" checked="checked" name="insert_service_shift_enable" value="1" data-toggle="enable" data-target="#insert-shift-days" />
								Shift following services down by </label>
								<input id="insert-shift-days" name="insert_service_shift_days" type="number" value="7" min="0" max="21" /> days
							
						</td>
					</tr>
				</table>
			</div>
			<div class="modal-footer">
				<input type="submit" class="btn" name="insert_service_trigger" value="Go" />
				<input type="button" class="btn" value="Cancel" data-dismiss="modal" aria-hidden="true" />
			</div>
		</div>		

		</form>
		<?php
	}


	function _printNewServiceRow($i, $running_date)
	{
			$class = ($running_date == $this->_insert_date) ? 'autofocus' : '';
			?>
			<tr>
				<td class="service-date"><?php print_widget('new_service_date['.$i.']', Array('type' => 'date', 'month_format' => 'M', 'class' => $class), $running_date); ?></td>
			<?php
			$j = 0;
			foreach ($this->_congregations as $congid) {
				?>
				<td class="left-tools">
					<?php if ($j != 0) echo '<img src="'.BASE_URL.'/resources/img/arrow_left_heavy_blue.png" class="clickable copy-left" title="Click to copy this service\'s details to the previous congregation" />'; ?>
				</td>
				<td class="service">
					<?php $this->_printServiceEditCell($congid, 'new_'.$i, Array()); ?>
				</td>
				<td class="right-tools">
					<?php if ($j != count($this->_congregations) -1) echo '<img src="'.BASE_URL.'/resources/img/arrow_right_heavy_blue.png" class="clickable copy-right" title="Click to copy this service\'s details to the next congregation" />'; ?>
				</td>
				<?php
				$j++;
			}
			?>
			</tr>
			<?php
		}


	function _printServiceEditCell($congid, $date, $data)
	{
		$f_topic  = "topic_title[$congid][$date]";
		$f_format = "format_title[$congid][$date]";
		$f_notes  = "notes[$congid][$date]";
		$f_refs   = "bible_refs[$congid][$date][]";
		$f_read   = "bible_to_read[$congid][$date][]";
		$f_preach = "bible_to_preach[$congid][$date][]";
		?>
		<table class="service-details">
			<tr>
				<th>Topic</th>
				<td class="topic">
					<input type="text" name="<?php echo $f_topic; ?>" value="<?php echo ents(array_get($data, 'topic_title')); ?>" />
				</td>
			</tr>
			<tr>
				<th>Texts</th>
				<td>
					<table class="expandable deletable table-hover">
					<?php
					$readings = array_get($data, 'readings');
					if (empty($readings)) {
						$readings = Array(Array('to_read' => 1, 'to_preach' => 1));
					}
					foreach ($readings as $reading) {
						?>
						<tr>
							<td>
								<input type="text" name="<?php echo $f_refs; ?>" class="bible-ref" value="<?php echo ents($this->_formatBible(array_get($reading, 'bible_ref', ''), FALSE)); ?>" />
							</td>
							<td class="bible-options expandable-delete-cell expandable-delete-cell-inline">

								<label title="to be read" class="preserve-value">
									R
									<?php
									/*  because checkboxes themselves don't get don't get submitted if not checked, and
									we need the "to_read" etc fields to match up with the actual bible refs,
									we use a hidden field for submission, and rely on JS in tb_lib to adjust
									the hidden field when the checkbox is clicked */
									?>
									<input type="checkbox"  class="toggle-next-hidden" />
									<input type="hidden" name="<?php echo $f_read; ?>" value="<?php echo (int)array_get($reading, 'to_read'); ?>" />
								</label>

								<label title="to be preached on" class="preserve-value">
									P
									<input type="checkbox" class="toggle-next-hidden bible-to-preach" />
									<input type="hidden" name="<?php echo $f_preach; ?>" value="<?php echo (int)array_get($reading, 'to_preach'); ?>" />
								</label>

								<img src="<?php echo BASE_URL; ?>/resources/img/arrow_up_thin_black.png" class="icon move-row-up" title="Move up" />
								<img src="<?php echo BASE_URL; ?>/resources/img/arrow_down_thin_black.png" class="icon move-row-down" title="Move down" />
							</td>
						</tr>
						<?php
					}
					?>
					</table>
				</td>
			</tr>
			<tr>
				<th>Format</th>
				<td class="format">
					<input type="text" name="<?php echo $f_format; ?>" value="<?php echo array_get($data, 'format_title'); ?>" />
					<i class="icon-chevron-down clickable toggle-next-tr <?php if (!empty($data['notes'])) echo 'got-notes'; ?>" title="Show notes" ></i>
				</td>
			</tr>
			<tr class="hide">
				<th>Notes</th>
				<td><textarea class="full-width-input" name="<?php echo $f_notes; ?>"><?php echo ents(array_get($data, 'notes')); ?></textarea></td>
			</tr>
		</table>
		<?php
	}

}
