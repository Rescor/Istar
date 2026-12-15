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

class ShowBattleHallPage extends AbstractGamePage
{
	public static $requireModule = MODULE_BATTLEHALL;

	function __construct()
    {
		parent::__construct();
	}

	function show()
	{
		global $USER, $LNG;
		$order  = HTTP::_GP('order', 'units') === 'date' ? 'date' : 'units';
		$sort   = HTTP::_GP('sort', 'desc');
		$sort   = strtoupper($sort) === "DESC" ? "DESC" : "ASC";

		// The hall of fame is the top 100 battles by losses whatever column it is sorted by:
		// the table also holds other battles. At equal losses the earlier battle ranks higher.
		$db = Database::get();
		$sql = "SELECT *, (
			SELECT DISTINCT
			IF(%%TOPKB_USERS%%.username = '', GROUP_CONCAT(%%USERS%%.username SEPARATOR ' & '), GROUP_CONCAT(%%TOPKB_USERS%%.username SEPARATOR ' & '))
			FROM %%TOPKB_USERS%%
			LEFT JOIN %%USERS%% ON uid = %%USERS%%.id
			WHERE %%TOPKB_USERS%%.rid = %%TOPKB%%.rid AND role = 1
		) as attacker,
		(
			SELECT DISTINCT
			IF(%%TOPKB_USERS%%.username = '', GROUP_CONCAT(%%USERS%%.username SEPARATOR ' & '), GROUP_CONCAT(%%TOPKB_USERS%%.username SEPARATOR ' & '))
			FROM %%TOPKB_USERS%%
			LEFT JOIN %%USERS%% ON uid = %%USERS%%.id
			WHERE %%TOPKB_USERS%%.rid = %%TOPKB%%.`rid` AND `role` = 2
		) as defender
		FROM %%TOPKB%% WHERE universe = :universe ORDER BY units DESC, time ASC LIMIT 100;";

		$top = $db->select($sql, array(
			':universe' => Universe::current()
		));

		foreach($top as $index => $data)
		{
			$top[$index]['place'] = $index + 1;
		}

		if($order === 'date')
		{
			// usort() is stable: battles of the same second keep the order of their places.
			usort($top, function($a, $b) use ($sort) {
				return $sort === 'ASC' ? (int) $a['time'] <=> (int) $b['time'] : (int) $b['time'] <=> (int) $a['time'];
			});
		}
		elseif($sort === 'ASC')
		{
			$top = array_reverse($top);
		}

		$TopKBList	= array();
		foreach($top as $data)
		{
			$TopKBList[]	= array(
				'place'		=> $data['place'],
				'result'	=> $data['result'],
				'date'		=> _date($LNG['php_tdformat'], $data['time'], $USER['timezone']),
				'time'		=> TIMESTAMP - $data['time'],
				'units'		=> $data['units'],
				'rid'		=> $data['rid'],
				'attacker'	=> $data['attacker'],
				'defender'	=> $data['defender'],
			);
		}

		$this->assign(array(
			'TopKBList'		=> $TopKBList,
			'sort'			=> $sort,
			'order'			=> $order,
		));

		$this->display('page.battleHall.default.tpl');
	}

	// The latest 100 battles: who fought whom and when. No losses and no report links:
	// a report shows the fleets, technologies and defense of the players.
	function recent()
	{
		global $USER, $LNG;

		$sql = "SELECT kb.`time`, kb.`result`,
		(
			SELECT GROUP_CONCAT(ku.`username` SEPARATOR ' & ')
			FROM %%TOPKB_USERS%% ku
			WHERE ku.`rid` = kb.`rid` AND ku.`role` = 1
		) AS attacker,
		(
			SELECT GROUP_CONCAT(ku.`username` SEPARATOR ' & ')
			FROM %%TOPKB_USERS%% ku
			WHERE ku.`rid` = kb.`rid` AND ku.`role` = 2
		) AS defender
		FROM %%TOPKB%% kb WHERE kb.`universe` = :universe ORDER BY kb.`time` DESC LIMIT 100;";

		$battles = Database::get()->select($sql, array(
			':universe' => Universe::current()
		));

		$battleList	= array();
		foreach($battles as $data)
		{
			$battleList[]	= array(
				'result'	=> $data['result'],
				'date'		=> _date($LNG['php_tdformat'], $data['time'], $USER['timezone']),
				'attacker'	=> (string) $data['attacker'],
				'defender'	=> (string) $data['defender'],
			);
		}

		$this->assign(array(
			'battleList'	=> $battleList,
		));

		$this->display('page.battleHall.recent.tpl');
	}
}