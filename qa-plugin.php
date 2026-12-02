<?php



	if (!defined('QA_VERSION')) { // don't allow this page to be requested directly from browser
			header('Location: ../../');
			exit;
	}

	// Relative path (from QA_INCLUDE_DIR) back to this plugin's own folder, used by the
	// qa_page_routing() override in qa-filtertags-overrides.php to point 'admin/flagged'
	// at our own copy of that page (needed because core's qa_db_flagged_post_qs_selectspec()
	// does not support the standard qa_to_override() mechanism - see README.md for details).
	if (!defined('QA_FILTERTAGS_INCLUDE_RELATIVE')) {
		define('QA_FILTERTAGS_INCLUDE_RELATIVE', '../qa-plugin/' . basename(__DIR__) . '/');
	}

	qa_register_plugin_module('module', 'qa-filtertags-admin.php', 'qa_filtertags_admin', 'Filter Tags Admin');
	
	qa_register_plugin_overrides('qa-filtertags-overrides.php', 'Filter Tags Override');

	qa_register_plugin_layer('qa-filtertags-layer.php', 'Filter Tags Layer');

	qa_register_plugin_module('page', 'qa-filtertags-manage-page.php', 'qa_filtertags_manage_page', 'Filter Tags Manage Page');

	qa_register_plugin_module('page', 'qa-filtertags-flagged-page.php', 'qa_filtertags_flagged_page', 'Filter Tags Flagged Page');

	/** SQL conditions on ^posts (unqualified columns) for the admin/flagged filter params, skipping the named ones. */
	function qa_filtertags_flagged_where(array $params, array $skip = [])
	{
		$w = [];
		if (!empty($params['filter_public']) && !in_array('filter_public', $skip, true) && ($globalTags = qa_opt('qa-filtertags-global'))) {
			$escaped = implode("','", array_map('qa_db_escape_string', array_map('trim', explode(',', $globalTags))));
			$w[] = "(CASE WHEN LEFT(type,1)='Q' THEN postid ELSE parentid END) NOT IN ("
				. "SELECT pt.postid FROM ^posttags pt JOIN ^words wd ON pt.wordid=wd.wordid WHERE wd.word IN ('" . $escaped . "'))";
		}
		$type = $params['filter_type'] ?? '';
		if (in_array($type, ['Q', 'A', 'C'], true) && !in_array('filter_type', $skip, true)) {
			$w[] = "LEFT(type,1)='" . $type . "'";
		}
		$reason = $params['filter_reason'] ?? '';
		if (!in_array('filter_reason', $skip, true)) {
			if ($reason === 'none') {
				$w[] = 'postid NOT IN (SELECT postid FROM ^flagreasons)';
			} elseif (is_numeric($reason) && (int)$reason >= 1) {
				$w[] = 'postid IN (SELECT postid FROM ^flagreasons WHERE reasonid=' . (int)$reason . ')';
			}
		}
		$ids = array_filter(array_map('intval', explode(',', (string)($params['filter_exclude_users'] ?? ''))));
		if ($ids && !in_array('filter_exclude_users', $skip, true)) {
			$w[] = 'IFNULL(userid,0) NOT IN (' . implode(',', $ids) . ')';
		}
		// handle-based filters; an unknown handle matches nothing (or excludes nothing)
		$qid = "IF(LEFT(^posts.type,1)='Q', ^posts.postid, (SELECT IF(LEFT(pp.type,1)='Q', pp.postid, pp.parentid) FROM ^posts pp WHERE pp.postid=^posts.parentid))";
		$byUser = [
			'filter_user' => '^posts.userid = %d',
			'filter_flagger' => '^posts.postid IN (SELECT fv.postid FROM ^uservotes fv WHERE fv.userid = %d AND fv.flag > 0)',
			'filter_quser' => "$qid IN (SELECT qq.postid FROM ^posts qq WHERE qq.userid = %d AND LEFT(qq.type,1)='Q')",
			'filter_exclude_quser' => "$qid NOT IN (SELECT qq.postid FROM ^posts qq WHERE qq.userid = %d AND LEFT(qq.type,1)='Q')",
		];
		foreach ($byUser as $key => $sql) {
			$handle = trim((string)($params[$key] ?? ''));
			if ($handle === '' || in_array($key, $skip, true)) {
				continue;
			}
			$uid = qa_db_read_one_value(qa_db_query_sub('SELECT userid FROM ^users WHERE handle = $', $handle), true);
			if ($uid !== null) {
				$w[] = sprintf($sql, (int)$uid);
			} elseif ($key !== 'filter_exclude_quser') {
				$w[] = '0';
			}
		}
		return $w ? ' AND ' . implode(' AND ', $w) : '';
	}

	/** Sort options for admin/flagged: key => [label, SQL expression on ^posts, direction]. */
	function qa_filtertags_flagged_sorts()
	{
		$flagDate = "COALESCE((SELECT MAX(fr.created) FROM ^flagreasons fr WHERE fr.postid=^posts.postid),"
			. " (SELECT MAX(COALESCE(uv.voteupdated, uv.votecreated)) FROM ^uservotes uv WHERE uv.postid=^posts.postid AND uv.flag>0), ^posts.created)";
		$qDate = "IF(LEFT(^posts.type,1)='Q', ^posts.created, (SELECT IF(LEFT(pp.type,1)='Q', pp.created,"
			. " (SELECT gp.created FROM ^posts gp WHERE gp.postid=pp.parentid)) FROM ^posts pp WHERE pp.postid=^posts.parentid))";
		return [
			'flags' => ['Most flags', '^posts.flagcount', 'DESC'],
			'flagged_new' => ['Recently flagged', $flagDate, 'DESC'],
			'flagged_old' => ['Oldest flagged', $flagDate, 'ASC'],
			'post_new' => ['Newest post', '^posts.created', 'DESC'],
			'post_old' => ['Oldest post', '^posts.created', 'ASC'],
			'q_new' => ['Newest question', $qDate, 'DESC'],
			'q_old' => ['Oldest question', $qDate, 'ASC'],
		];
	}
/*
	Omit PHP closing tag to help avoid accidental output
*/
