<?php

/**
 *  2Moons 
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

require_once 'includes/classes/cronjob/CronjobTask.interface.php';

class CleanerCronjob implements CronjobTask
{
	const BATCH_SIZE = 10000;
	const STAT_HISTORY_DAILY_DAYS = 90;

	// Deletes in batches so a large cleanup does not lock a table for long,
	// and the batches already done stay done if the process gets killed.
	private function deleteInBatches($sql, array $params = array())
	{
		$db	= Database::get();
		do {
			$db->delete($sql.' LIMIT '.self::BATCH_SIZE.';', $params);
		} while($db->rowCount() >= self::BATCH_SIZE);
	}

	function run()
	{
        $config	= Config::get(ROOT_UNI);

		$unis	= Universe::availableUniverses();
	
		//Delete old messages
		$del_before 	= TIMESTAMP - ($config->del_oldstuff * 86400);
		$del_inactive 	= TIMESTAMP - ($config->del_user_automatic * 86400);
		$del_deleted 	= TIMESTAMP - ($config->del_user_manually * 86400);
		$del_messages 	= TIMESTAMP - ($config->message_delete_days * 86400);

		// del_user_automatic = 0 means "never delete inactive players"
		if($del_inactive === TIMESTAMP)
		{
			$del_inactive = 0;
		}

		// Only system messages expire. Private (1), alliance (2) and news (50) messages
		// are kept until the player deletes them.
		$sql	= 'DELETE FROM %%MESSAGES%% WHERE `message_type` IN (0, 3, 4, 5, 15, 99) AND `message_time` < :time';
		$this->deleteInBatches($sql, array(
			':time'	=> $del_before
		));

		$sql	= 'DELETE FROM %%ALLIANCE%% WHERE `ally_members` = 0;';
		Database::get()->delete($sql);

		$sql	= 'DELETE FROM %%PLANETS%% WHERE `destruyed` < :time AND `destruyed` != 0;';
		Database::get()->delete($sql, array(
			':time'	=> TIMESTAMP
		));

		$sql	= 'DELETE FROM %%SESSION%% WHERE `lastonline` < :time;';
		Database::get()->delete($sql, array(
			':time'	=> TIMESTAMP - SESSION_LIFETIME
		));

		$sql	= 'DELETE FROM %%FLEETS_EVENT%% WHERE fleetID NOT IN (SELECT fleet_id FROM %%FLEETS%%);';
		Database::get()->delete($sql);

		$sql	= 'UPDATE %%USERS%% SET `email_2` = `email` WHERE `setmail` < :time;';
		Database::get()->update($sql, array(
			':time'	=> TIMESTAMP
		));

		$sql	= 'SELECT `id` FROM %%USERS%% WHERE `authlevel` = :authlevel
		AND ((`db_deaktjava` != 0 AND `db_deaktjava` < :timeDeleted) OR `onlinetime` < :timeInactive);';

		$deleteUserIds = Database::get()->select($sql, array(
			':authlevel'	=> AUTH_USR,
			':timeDeleted'	=> $del_deleted,
			':timeInactive'	=> $del_inactive
		));

		if(!empty($deleteUserIds))
		{
			foreach($deleteUserIds as $dataRow)
			{
				PlayerUtil::deletePlayer($dataRow['id']);
			}	
		}
		
		// Keep the battles of the hall of fame, the top 100 by losses (at equal losses the
		// earlier battle ranks higher), and of the recent battles page, the latest 100.
		foreach($unis as $uni)
		{
			$sql	= 'SELECT `units`, `time` FROM %%TOPKB%% WHERE `universe` = :universe ORDER BY `units` DESC, `time` ASC LIMIT 99,1;';

			$battleHallLast	= Database::get()->selectSingle($sql, array(
				':universe'	=> $uni
			));

			// Fewer than 100 battles: all of them are shown on both pages.
			if($battleHallLast === false)
			{
				continue;
			}

			$sql	= 'SELECT `time` FROM %%TOPKB%% WHERE `universe` = :universe ORDER BY `time` DESC LIMIT 99,1;';

			$recentBattlesLast	= Database::get()->selectSingle($sql, array(
				':universe'	=> $uni
			), 'time');

			$sql	= 'DELETE %%TOPKB%%, %%TOPKB_USERS%%
			FROM %%TOPKB%%
			LEFT JOIN %%TOPKB_USERS%% USING (rid)
			WHERE `universe` = :universe
			AND `time` < :recentTime
			AND (`units` < :hallUnits OR (`units` = :hallUnitsEqual AND `time` > :hallTime));';

			Database::get()->delete($sql, array(
				':universe'			=> $uni,
				':recentTime'		=> $recentBattlesLast,
				':hallUnits'		=> $battleHallLast['units'],
				':hallUnitsEqual'	=> $battleHallLast['units'],
				':hallTime'			=> $battleHallLast['time']
			));
		}

		$sql	= 'DELETE FROM %%RW%% WHERE `time` < :time AND `rid` NOT IN (SELECT `rid` FROM %%TOPKB%%)';
		$this->deleteInBatches($sql, array(
			':time'	=> $del_before
		));

		// The bash protection counts attacks that arrived within BASH_TIME, and attack
		// missions update the log rows of fleets still in flight.
		$sql	= 'DELETE FROM %%LOG_FLEETS%% WHERE `fleet_start_time` < :time AND `fleet_id` NOT IN (SELECT `fleet_id` FROM %%FLEETS%%)';
		$this->deleteInBatches($sql, array(
			':time'	=> min($del_before, TIMESTAMP - BASH_TIME)
		));

		// Keep the last run of every job: the statistics pages show it as the update time.
		$sql	= 'DELETE FROM %%CRONJOBS_LOG%% WHERE `executionTime` < :time
		AND (`cronjobId`, `executionTime`) NOT IN (SELECT * FROM (SELECT `cronjobId`, MAX(`executionTime`) FROM %%CRONJOBS_LOG%% GROUP BY `cronjobId`) AS lastRuns)';
		$this->deleteInBatches($sql, array(
			':time'	=> Database::formatDate(TIMESTAMP - 30 * 86400)
		));

		$sql	= 'DELETE FROM %%MESSAGES%% WHERE `message_deleted` < :time';
		$this->deleteInBatches($sql, array(
			':time'	=> $del_messages
		));

		// Stat history: a snapshot for every day of the last STAT_HISTORY_DAILY_DAYS days,
		// older ones only for Mondays, kept for good.
		$sql	= 'DELETE FROM %%STAT_HISTORY%% WHERE `stat_date` < :date AND WEEKDAY(`stat_date`) != 0';
		$this->deleteInBatches($sql, array(
			':date'	=> date('Y-m-d', TIMESTAMP - self::STAT_HISTORY_DAILY_DAYS * 86400)
		));

		// History of players and alliances that no longer exist (e.g. empty alliances
		// deleted above)
		$sql	= 'DELETE h FROM %%STAT_HISTORY%% AS h
		LEFT JOIN %%USERS%% AS u ON h.stat_type = 1 AND u.id = h.id_owner
		LEFT JOIN %%ALLIANCE%% AS a ON h.stat_type = 2 AND a.id = h.id_owner
		WHERE u.id IS NULL AND a.id IS NULL;';
		Database::get()->delete($sql);
	}
}