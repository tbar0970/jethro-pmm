<?php
include_once 'include/db_object.class.php';
class Roster_Role extends DB_Object
{
	protected $_load_permission_level = NULL;
	protected $_save_permission_level = PERM_MANAGEROSTERS;
	var $_volunteers = NULL;

	function __construct($id=NULL) {
		parent::__construct($id);

		if (!$this->id) {
			$this->fields['active']['editable'] = false;
		}

		if (!empty($_REQUEST['congregationid'])) {
			$_SESSION['role_congregationid'] = $_REQUEST['congregationid'];
		} else if (empty($id) && !empty($_SESSION['role_congregationid'])) {
			$this->values['congregationid'] = array_get($_SESSION, 'role_congregationid');
		}
	}

	protected static function _getFields()
	{
		
		$fields = Array(
			'title'		=> Array(
									'type'		=> 'text',
									'maxlength'	=> 128,
									'initial_cap'	=> TRUE,
									'allow_empty' => FALSE,
								   ),
			'congregationid'	=> Array(
									'type'				=> 'reference',
									'references'		=> 'congregation',
									'label'				=> 'Congregation',
									'show_id'			=> FALSE,
									'order_by'			=> 'meeting_time',
									'allow_empty'		=> TRUE,
									'filter'			=> function($x) {$y = $x->getValue("meeting_time"); return !empty($y);},
									'note'				=> 'Only congregations that can contain services are available here',
								   ),
			'active'		=> Array(
									'type'			=> 'select',
									'options'		=> Array(1 => 'Yes', 0 => 'No'),
									'default'		=> '1',
									'note'			=> 'When a role is no longer to be used, mark it as inactive'
							   ),
			'assign_multiple'	=> Array(
									'type'			=> 'select',
									'options'		=> Array(1 => 'Yes', 0 => 'No'),
									'default'		=> 0,
									'note'			=> 'Whether multiple people can be assigned to this role on a given date'
							   ),
			'volunteer_group'		=> Array(
									'type'		=> 'reference',
									'references' => 'person_group',
									'label'		=> 'Volunteers Group',
									'order_by'	=> 'name',
									'allow_empty'	=> true,
									'note'			=> 'Group of individuals who can be assigned to this role. If blank, any person can be assigned'
								   ),
			'details'		=> Array(
									'type'		=> 'html',
									'label'		=> 'Role description',
									'note'		=> 'These details are shown when somebody clicks the role title in a published roster'
								   ),
		);
		return $fields;
	}
	
	/**
	 * Get foreign keys to apply to this class's DB table
	 */
	public function getForeignKeys()
	{
		return Array('roster_role.volunteer_group' => '_person_group(id)');
	}


	function printFieldInterface($name, $prefix='')
	{
		if (($name == 'volunteer_group') && (empty($this->id) || $this->haveLock())) {
			$GLOBALS['system']->includeDBClass('person_group');
			$value = array_get($this->values, $name);
			Person_Group::printChooser($prefix.$name, $value, '(None)');
		} else if ($name == 'teams') {
			Person_Group::printMultiChooser('teams', $this->values['teams'] ?? []);
		} else {
			if ($name == 'active') {
				$memberships = $this->getViewMemberships();
				if ($memberships && $this->getValue('active')) {
					echo 'Yes<br />';
					$this->fields['active']['note'] = 'This role cannot be deactvated because it is used in '.count($memberships).' roster views.';
					return;
				}
			}
			parent::printFieldInterface($name, $prefix);
		}
	}

	function printFieldValue($name, $value=NULL)
	{
		switch ($name) {
			case 'details':
				$url = BASE_URL.'/public/?view=_roster_role_description&role='.$this->id;
				if (PUBLIC_ROSTER_SECRET) $url .= '&secret='.PUBLIC_ROSTER_SECRET;
				echo '<a class="pull-right" target="publicrole" href="'.$url.	'"><i class="icon-share"></i>View in public area</a>';
				echo '<div class="text">'.$this->getValue($name).'</div>';
				break;
			case 'teams':
				echo implode(', ', array_map(function ($val) {
					$group = new Person_Group($val);
					return '<a href="?view=groups&groupid='.(int)$val.'">'.ents($group->getValue('name')).'</a>';
				}, $this->getValue($name) ?? []));
				break;
			case 'volunteer_group':
				if ($val = $this->getValue($name)) {
					$group = new Person_Group($val);
					echo '<a href="?view=groups&groupid='.(int)$val.'">'.ents($group->getValue('name')).'</a>';
				}
				break;
			default:
				parent::printFieldValue($name, $value);
		}
	}
	
	function printForm($prefix='', $fields=NULL)
	{
		$this->fields = array_slice($this->fields, 0, 5) + [
			'teams' => [
				'type' => 'reference',
				'references' => 'person_group',
				'label' => 'Team Groups',
				'order_by' => 'name',
				'allow_empty' => true,
				'allow_multiple' => true,
				'note' => 'Groups whose members can be assigned to this role as a batch, eg. \'Band 1\''
			]
		] + $this->fields;
		parent::printForm($prefix, $fields);
		unset($this->fields['teams']);
	}

	function processForm($prefix='', $fields=NULL)
	{
		parent::processForm($prefix, $fields);
		
		$this->values['teams'] = $this->getValue('assign_multiple') ? ($_POST['teams'] ?? []) : [];
	}

	public function load($id)
	{
		$res = parent::load($id);
		if ($this->id) {
			$db = $GLOBALS['db'];
			$SQL = 'SELECT person_group_id FROM roster_role_team WHERE roster_role_id = '.$db->quote($this->id);
			$this->values['teams'] = $db->queryCol($SQL);
		}
		return $res;
	}

	public function save()
	{
		$res = parent::save();
		if ($res) {
			$this->_saveVolunteerTeams();
		}
		return $res;
	}

	private function _saveVolunteerTeams()
	{
		$db = $GLOBALS['db'];
		$db->exec('DELETE FROM roster_role_team WHERE roster_role_id = '.$db->quote($this->id));
		
		$sets = [];
		foreach ($this->values['teams'] as $group_id) {
			if (!$group_id) {
				continue;
			}
			$sets[] = '('.$db->quote($this->id).', '.$db->quote($group_id).')';
		}
		if (!empty($sets)) {
			$SQL = 'INSERT INTO roster_role_team
					(roster_role_id, person_group_id)
					VALUES
					'.implode(",\n", $sets);
			$db->exec($SQL);
		}
	}

	function printSummary()
	{
		$this->fields = array_slice($this->fields, 0, 5) + [
			'teams' => [
				'type' => 'reference',
				'references' => 'person_group',
				'label' => 'Team Groups',
				'order_by' => 'name',
				'allow_empty' => true,
				'allow_multiple' => true
			]
		] + $this->fields;
		parent::printSummary();
		unset($this->fields['teams']);
	}

    /**
     * Return a list of persons from the person_group of this role's overall 'volunteer_group',
     * and any associated 'teams', groups that can be assigned to this role as a batch.
     *
     * @param bool   $individuals     If true, do not group 'teams' into a single list item
     *                                with the team's group name, but instead return the persons
     *                                in those groups as distinct items.
     * @param bool   $emailsRequired  If true, only return persons with an e-mail address.
     *                                If true and 'individuals' is not true,
     *                                does not filter out people from the grouped team.
     */
	function _getVolunteers($individuals=false, $emailsRequired=false)
	{
		if (is_null($this->_volunteers)) {
			$this->_volunteers = Array();
			
			$full_name = fn($details) => $details['first_name'].' '.$details['last_name'];
			if ($this->getValue('volunteer_group')) {
				$group = $GLOBALS['system']->getDBObject('person_group', $this->getValue('volunteer_group'));
				if ($group) {
					$params = Array('!(status' => Person_Status::getArchivedIDs());
					foreach ($group->getMembers($params) as $id => $details) {
						if ($emailsRequired && empty($details['email'])) {
							continue;
						}
						$this->_volunteers[$id] = $full_name($details);
					}
				}
			}
			
			foreach ($this->getValue('teams') as $team) {
				$group = $GLOBALS['system']->getDBObject('person_group', $team);
				if ($group) {
					$members = $group->getMembers();
					if ($members) {
						if ($individuals) {
							foreach ($members as $id => $details) {
								if ($emailsRequired && empty($details['email'])) {
									continue;
								}
								$this->_volunteers[$id] = $full_name($details);
							}
						} else {
							$memberNames = implode(', ', array_map($full_name, $members));
							if (strlen($memberNames) > 30) {
								$memberNames = substr($memberNames, 0, 27).'...';
							}
							$this->_volunteers['team'.implode(',', array_keys($members))] = 'Team: '.$group->getValue('name').' ('.$memberNames.')';
						}
					}
				}
			}
		}
		return $this->_volunteers;
	}


	function getInstancesQueryComps($params, $logic, $order)
	{
		$res = parent::getInstancesQueryComps($params, $logic, $order);
		$res['select'][] = 'g.name as volunteer_group_name, c.name as congregation_name';
		$res['from'] = '('.$res['from'].') 
							LEFT OUTER JOIN person_group g ON roster_role.volunteer_group = g.id
							LEFT OUTER JOIN congregation c ON roster_role.congregationid = c.id';
		return $res;
	}
	
	/**
	 * Get the roster views in which this role is used
	 */
	function getViewMemberships()
	{
		$SQL = 'SELECT * from roster_view_role_membership
				WHERE roster_role_id = '.(int)$this->id;
		return $GLOBALS['db']->queryAll($SQL);
	}

	function _printUnlistedAlloceeOption($personid)
	{
		$person = $GLOBALS['system']->getDBObject('person', $personid);
		?>
		<option value="<?php echo (int)$personid; ?>" class="unlisted-allocee" selected="selected" title="This person is not in the volunteer group for this role"><?php echo ents($person->toString()); ?></option>
		<?php
	}
	
	private function _printChooserOption($vid, $name, $selectedid, $absentees)
	{
		$sel = $dis = $note = '';
		if ($vid == $selectedid) {
			$sel = ' selected="selected" ';
			if (in_array($vid, $absentees)) {
				$note = ' !! ABSENT !!';
			}
		} else {
			if (in_array($vid, $absentees)) {
				$note = ' (absent)';
				$dis = ' disabled="disabled" ';
			}
		}
		?>
		<option value="<?php echo $vid; ?>"<?php echo $sel.$dis;?>><?php echo ents($name).$note; ?></option>
		<?php
	}

	/**
	* Print a widget for choosing people to fulfill this role, using the volunteer group if applicable
	*/
	function printChooser($date, $currentval=Array(''), $absentees=Array())
	{
		if ($groupid = $this->getValue('volunteer_group')) {
            $volunteers = $this->_getVolunteers();
			if ($this->getValue('assign_multiple')) {
				if (empty($currentval)) $currentval = Array('');
				?>
				<table class="expandable deletable no-borders no-padding" data-expandable-key="select">
				<?php
				foreach ($currentval as $id) {
					?>
					<tr><td>
					<select name="assignees[<?php echo $this->id; ?>][<?php echo $date; ?>][]">
						<option value=""></option>
					<?php
					if (!empty($id) && !isset($volunteers[$id])) $this->_printUnlistedAlloceeOption($id);
					foreach ($volunteers as $vid => $name) {
						$this->_printChooserOption($vid, $name, $id, $absentees);
					}
					?>
						<option class="other">Other...</option>
					</select>
					</td></tr>
					<?php
				}
				?>
				</table>
				<?php
			} else {
				$currentID = reset($currentval);
				?>
				<select name="assignees[<?php echo $this->id; ?>][<?php echo $date; ?>]">
					<option value=""></option>
				<?php
				if (!empty($currentID) && !isset($volunteers[$currentID])) $this->_printUnlistedAlloceeOption($currentID);
				foreach ($volunteers as $id => $name) {
					$this->_printChooserOption($id, $name, $currentID, $absentees);
				}
				?>
					<option class="other">Other...</option>
				</select>
				<?php
			}
		} else {
			$GLOBALS['system']->includeDBClass('person');
			if ($this->getValue('assign_multiple')) {
				Person::printMultipleFinder('assignees['.$this->id.']['.$date.']', $currentval, $date);
				// Sentinel: always submit something so processAllocations can distinguish
				// "user deleted all assignees" from "cell was read-only (not submitted at all)".
				echo '<input type="hidden" name="assignees_submitted['.$this->id.']['.$date.']" value="1" />';
			} else {
				$currentID = (int)reset($currentval);
				Person::printSingleFinder('assignees['.$this->id.']['.$date.']', $currentID, $date);
			}
		}
	}

	/**
	* Print a widget for choosing an individual person to fulfill this role
	*/
	function printAssigneeChooser($date, $currentID)
	{
		if ($groupid = $this->getValue('volunteer_group')) {
            ?>
			<select name="assignees[<?php echo $this->id; ?>][<?php echo $date; ?>]">
			<?php
			$volunteers = $this->_getVolunteers(individuals: true, emailsRequired: true);
            $absentees = [];
			$absences = $GLOBALS['system']->getDBObjectData('planned_absence',
																Array(
																	'>=end_date' => $date,
																	'<=start_date' => $date,
																),
																'AND');
            foreach ($absences as $ab) {
            	$absentees[] = $ab['personid'];
            }
			foreach ($volunteers as $id => $name) {
				$this->_printChooserOption($id, $name, $currentID, $absentees);
			}
			?>
			</select>
			<?php
		} else {
			$GLOBALS['system']->includeDBClass('person');
			Person::printSingleFinder('assignees['.$this->id.']['.$date.']', $currentID, $date);
		}
	}

	public function canEditAssignments() {
		if ($this->getValue('volunteer_group')) {
			$group = $GLOBALS['system']->getDBObject('person_group', $this->getValue('volunteer_group'));
			if (!$group) {
				return FALSE; // there is a volunteer group but we cannot access it
			}
		}
		return TRUE;
	}

	/**
	 * Whether to allow role descriptions to be viewed in the public area.
	 */
	public static function allowPublicDescriptions()
	{
		if (!ifdef('PUBLIC_AREA_ENABLED', 1)) {
			// Public area is disabled altogether
			return FALSE;
		}
		if (ifdef('PUBLIC_ROSTER_SECRET')) {
			// A secret is used in public roster URLs, so allow descriptions
			return TRUE;
		}
		$views = $GLOBALS['system']->getDBObjectData('roster_view', Array('visibility' => 'public'), 'AND', 'name');
		if (!empty($views)) {
			// There is at least one public roster view, so allow public descriptions
			return TRUE;
		}
		// Otherwise, since there is no secret code, and no public roster views, don't allow public descriptions.
		return FALSE;
	}

}
