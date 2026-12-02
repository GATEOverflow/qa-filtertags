<?php

if (!defined('QA_VERSION')) {
	header('Location: ../../');
	exit;
}

class qa_html_theme_layer extends qa_html_theme_base
{
	function nav($navtype, $level = null)
	{
		if ($navtype === 'sub')
			$this->add_flagged_sub_nav();

		qa_html_theme_base::nav($navtype, $level);
	}

	private function add_flagged_sub_nav()
	{
		if (!qa_get_logged_in_userid())
			return;

		$parts = explode('/', qa_request());
		$handle = null;
		$selected = false;

		if ($parts[0] === 'user' && isset($parts[1]) && $parts[1] !== '') {
			// profile, questions, answers, wall pages of a user
			$handle = urldecode($parts[1]);
		} elseif ($parts[0] === 'flagged' && isset($parts[1]) && $parts[1] === 'user') {
			// the flagged page itself
			$handle = (isset($parts[2]) && $parts[2] !== '') ? urldecode($parts[2]) : qa_get_logged_in_handle();
			$selected = true;
		}

		if ($handle === null)
			return;

		// Only the user themselves or admins can see this tab
		$isOwn = (strcasecmp($handle, qa_get_logged_in_handle()) === 0);
		if (!$isOwn && qa_get_logged_in_level() < QA_USER_LEVEL_ADMIN)
			return;

		if (isset($this->content['navigation']['sub']['flagged']))
			return;

		$this->content['navigation']['sub']['flagged'] = array(
			'label' => 'Flagged',
			'url' => qa_path_html('flagged/user/' . $handle),
			'selected' => $selected,
		);
	}

	function main_parts($content)
	{
		// Add filter toolbar on admin/flagged and flagged/user/* pages
		$req = qa_request();
		$isAdminFlagged = ($req === 'admin/flagged');
		$isUserFlagged  = ((strpos($req, 'flagged/user/') === 0) || (strpos($req, 'flagged/user') === 0));

		if ($isAdminFlagged || $isUserFlagged) {
			$currentPublic = qa_get('filter_public');
			$currentType = qa_get('filter_type');
			$currentReason = qa_get('filter_reason');

			// Build current params to preserve across filter changes
			$params = [];
			if ($currentPublic) $params['filter_public'] = '1';
			if ($currentType) $params['filter_type'] = $currentType;
			if ($currentReason) $params['filter_reason'] = $currentReason;
			$userFilters = ['filter_user' => 1, 'filter_umode' => 1, 'filter_uexclude' => 1];
			if ($isAdminFlagged && trim((string)qa_get('filter_user')) !== '') {
				$params['filter_user'] = trim((string)qa_get('filter_user'));
				if (in_array(qa_get('filter_umode'), ['post', 'flag'], true)) $params['filter_umode'] = qa_get('filter_umode');
				if (qa_get('filter_uexclude')) $params['filter_uexclude'] = '1';
			}
			$sorts = qa_filtertags_flagged_sorts();
			$currentSort = isset($sorts[qa_get('sort')]) && $isAdminFlagged ? qa_get('sort') : '';
			if ($currentSort) $params['sort'] = $currentSort;
			// post counts per type / reason under the other active filters (admin/flagged only)
			$typeCounts = $reasonCounts = [];
			if ($isAdminFlagged) {
				$base = "FROM ^posts WHERE flagcount>0 AND type IN ('Q', 'A', 'C')";
				$typeCounts = qa_db_read_all_assoc(qa_db_query_sub(
					"SELECT LEFT(type,1) t, COUNT(*) n $base" . qa_filtertags_flagged_where($params, ['filter_type']) . ' GROUP BY t'
				), 't', 'n');
				$reasonWhere = qa_filtertags_flagged_where($params, ['filter_reason']);
				$reasonCounts = qa_db_read_all_assoc(qa_db_query_sub(
					"SELECT fr.reasonid r, COUNT(DISTINCT fr.postid) n FROM ^flagreasons fr WHERE fr.postid IN (SELECT postid $base$reasonWhere) GROUP BY fr.reasonid"
				), 'r', 'n');
				$reasonCounts['none'] = qa_db_read_one_value(qa_db_query_sub(
					"SELECT COUNT(*) $base$reasonWhere AND postid NOT IN (SELECT postid FROM ^flagreasons)"
				));
				$typeCounts[''] = array_sum($typeCounts);
				$reasonCounts[''] = qa_db_read_one_value(qa_db_query_sub("SELECT COUNT(*) $base$reasonWhere"));
			}
			$cnt = function ($counts, $key) {
				return $counts ? ' <span style="opacity:.7">(' . (int)($counts[$key] ?? 0) . ')</span>' : '';
			};

			// Base path differs per page
			if ($isUserFlagged) {
				$parts = explode('/', $req);
				$basePath = 'flagged/user/' . ((isset($parts[2]) && $parts[2] !== '') ? $parts[2] : qa_get_logged_in_handle());
				//error_log("Base path: " . $basePath);
			} else {
				$basePath = 'admin/flagged';
			}

			$activeStyle = 'background:#1a237e;color:#fff;border-color:#1a237e;';
			$btnStyle = 'display:inline-block;padding:6px 12px;border:1px solid #ccc;border-radius:6px;text-decoration:none;font-size:.82em;font-weight:500;color:#333;cursor:pointer;position:relative;z-index:11;';

			$html  = '<style>';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar{background:#1e1e2e!important;border-color:#3a3a4a!important;}';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar .qffb-label{color:#8a8aaa!important;}';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar a.qffb-btn{color:#ccc!important;border-color:#4a4a5a!important;background:#2a2a3e;}';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar a.qffb-btn:hover{background:#2e2e42!important;}';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar a.qffb-btn.qffb-active{background:#1a237e!important;color:#fff!important;border-color:#3949ab!important;}';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar .qffb-handle{background:#16161f!important;border-color:#4a4a5a!important;color:#ddd!important;}';
			$html .= '.qffb-dd-item:hover,.qffb-dd-item.on{background:#e3f2fd;}';
			$html .= '[data-theme="dark"] .qffb-picker,[data-theme="dark"] .qffb-dd{background:#16161f!important;border-color:#4a4a5a!important;color:#ddd;}';
			$html .= '[data-theme="dark"] .qffb-dd-item:hover,[data-theme="dark"] .qffb-dd-item.on{background:#2a2a3e;}';
			$html .= '[data-theme="dark"] .qffb-chip{background:#283593!important;color:#e8eaf6!important;}';
			$html .= '[data-theme="dark"] .qa-flagged-filter-bar button.qffb-btn{color:#ccc!important;border-color:#4a4a5a!important;}';
			$html .= '[data-theme="dark"] .qffb-user-item{color:#ddd;}';
			$html .= '</style>';

			$html .= '<div class="qa-flagged-filter-bar" style="margin:0 0 18px;padding:14px 18px;background:#f8f9fa;border:1px solid #e0e0e0;border-radius:8px;position:relative;z-index:10;">';
			$html .= '<div class="qffb-label" style="font-size:.82em;font-weight:600;color:#555;text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px;">Filters</div>';

			// Row 1: Visibility filter
			$html .= '<div style="margin-bottom:10px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">';
			$html .= '<span class="qffb-label" style="font-size:.82em;color:#666;font-weight:500;min-width:70px;">Visibility:</span>';
			$p = $params; unset($p['filter_public']);
			$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . (!$currentPublic ? ' qffb-active' : '') . '" style="' . $btnStyle . (!$currentPublic ? $activeStyle : '') . '">All</a>';
			$p['filter_public'] = '1';
			$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . ($currentPublic ? ' qffb-active' : '') . '" style="' . $btnStyle . ($currentPublic ? $activeStyle : '') . '">Public Only (no filter tags)</a>';
			$html .= '</div>';

			// Row 2: Post type filter
			$html .= '<div style="margin-bottom:10px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">';
			$html .= '<span class="qffb-label" style="font-size:.82em;color:#666;font-weight:500;min-width:70px;">Type:</span>';
			$p = $params; unset($p['filter_type']);
			$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . (!$currentType ? ' qffb-active' : '') . '" style="' . $btnStyle . (!$currentType ? $activeStyle : '') . '">All' . $cnt($typeCounts, '') . '</a>';
			foreach (['Q' => 'Questions', 'A' => 'Answers', 'C' => 'Comments'] as $code => $label) {
				$p['filter_type'] = $code;
				$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . ($currentType === $code ? ' qffb-active' : '') . '" style="' . $btnStyle . ($currentType === $code ? $activeStyle : '') . '">' . $label . $cnt($typeCounts, $code) . '</a>';
			}
			$html .= '</div>';

			// Row 3: Flag reason filter
			$reasons = [
				1 => 'Quality', 2 => 'Spam', 3 => 'Rude',
				4 => 'Needs Edit', 5 => 'Duplicate', 6 => 'Copied', 7 => 'Prohibited', 100 => 'Not Wrong', 101 => 'Not Bad'
			];
			$html .= '<div style="margin-bottom:10px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">';
			$html .= '<span class="qffb-label" style="font-size:.82em;color:#666;font-weight:500;min-width:70px;">Reason:</span>';
			$p = $params; unset($p['filter_reason']);
			$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . (!$currentReason ? ' qffb-active' : '') . '" style="' . $btnStyle . (!$currentReason ? $activeStyle : '') . '">All' . $cnt($reasonCounts, '') . '</a>';
			foreach ($reasons as $rid => $rlabel) {
				$p['filter_reason'] = $rid;
				$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . ((int)$currentReason === $rid ? ' qffb-active' : '') . '" style="' . $btnStyle . ((int)$currentReason === $rid ? $activeStyle : '') . '">' . $rlabel . $cnt($reasonCounts, $rid) . '</a>';
			}
			$p['filter_reason'] = 'none';
			$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . ($currentReason === 'none' ? ' qffb-active' : '') . '" style="' . $btnStyle . ($currentReason === 'none' ? $activeStyle : '') . '">No Reason' . $cnt($reasonCounts, 'none') . '</a>';
			$html .= '</div>';

			if ($isAdminFlagged) {
				$html .= '<form method="get" action="' . qa_path_html($basePath) . '" style="margin-bottom:10px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">';
				$html .= '<span class="qffb-label" style="font-size:.82em;color:#666;font-weight:500;min-width:70px;">User:</span>';
				foreach (array_diff_key($params, $userFilters) as $k => $v) {
					$html .= '<input type="hidden" name="' . qa_html($k) . '" value="' . qa_html($v) . '">';
				}
				$fieldStyle = 'padding:5px 8px;border:1px solid #ccc;border-radius:6px;font-size:.82em;';
				$html .= '<select name="filter_uexclude" class="qffb-handle" style="' . $fieldStyle . '">'
					. '<option value="">Show only</option><option value="1"' . (!empty($params['filter_uexclude']) ? ' selected' : '') . '>Exclude</option></select>';
				$html .= '<select name="filter_umode" class="qffb-handle" style="' . $fieldStyle . '">';
				foreach (['question' => 'posts on questions by', 'post' => 'posts by', 'flag' => 'posts flagged by'] as $mode => $label) {
					$html .= '<option value="' . $mode . '"' . (($params['filter_umode'] ?? 'question') === $mode ? ' selected' : '') . '>' . $label . '</option>';
				}
				$html .= '</select>';
				$html .= '<input type="hidden" name="filter_user" value="' . qa_html($params['filter_user'] ?? '') . '">';
				$html .= '<div class="qffb-picker" style="position:relative;display:flex;flex-wrap:wrap;gap:4px;align-items:center;min-width:260px;max-width:520px;' . $fieldStyle . 'background:#fff;cursor:text;">'
					. '<input type="text" class="qffb-picker-input" placeholder="type a user…" autocomplete="off" style="border:none;outline:none;flex:1;min-width:110px;font-size:1em;background:transparent;color:inherit;">'
					. '<div class="qffb-dd" style="display:none;position:absolute;left:0;top:100%;margin-top:2px;width:100%;max-height:260px;overflow-y:auto;background:#fff;border:1px solid #ccc;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,.15);z-index:50;"></div></div>';
				$html .= '<button type="submit" class="qffb-btn" style="' . $btnStyle . 'background:none;">Apply</button>';
				if (array_intersect_key($params, $userFilters)) {
					$html .= '<a href="' . qa_path_html($basePath, array_diff_key($params, $userFilters)) . '" class="qffb-btn qffb-user-clear" style="' . $btnStyle . '">Clear</a>';
				}
				$html .= '</form>';
				// flagged-post counts per user for each mode, under the other active filters
				$fw = "FROM ^posts WHERE flagcount>0 AND type IN ('Q','A','C')" . qa_filtertags_flagged_where($params, ['filter_user']);
				$counts = [
					'post' => "SELECT userid, COUNT(*) n $fw GROUP BY userid",
					'flag' => "SELECT v.userid, COUNT(*) n FROM ^uservotes v WHERE v.flag>0 AND v.postid IN (SELECT postid $fw) GROUP BY v.userid",
					'question' => "SELECT q.userid, COUNT(*) n FROM (SELECT IF(LEFT(^posts.type,1)='Q', ^posts.postid, (SELECT IF(LEFT(pp.type,1)='Q', pp.postid, pp.parentid) FROM ^posts pp WHERE pp.postid=^posts.parentid)) qid $fw) s"
						. ' JOIN ^posts q ON q.postid=s.qid GROUP BY q.userid',
				];
				$byUser = [];
				foreach ($counts as $mode => $sql) {
					foreach (qa_db_read_all_assoc(qa_db_query_sub($sql)) as $r) {
						if ($r['userid'] !== null) $byUser[(int)$r['userid']][$mode] = (int)$r['n'];
					}
				}
				$names = $byUser ? qa_db_read_all_assoc(qa_db_query_sub('SELECT userid, handle FROM ^users WHERE userid IN (#)', array_keys($byUser)), 'userid', 'handle') : [];
				$users = [];
				foreach ($byUser as $uid => $c) {
					if (isset($names[$uid])) $users[] = [$names[$uid], $c + ['question' => 0, 'post' => 0, 'flag' => 0]];
				}
				$html .= '<script>var qffbUsers=' . json_encode($users, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
				$html .= <<<'JS'
<script>
(function () {
	var KEY = 'qa_flagged_userfilter';
	var form = document.querySelector('.qa-flagged-filter-bar .qffb-picker') && document.querySelector('.qa-flagged-filter-bar .qffb-picker').closest('form');
	if (!form) return;
	var hidden = form.querySelector('input[name=filter_user]'), picker = form.querySelector('.qffb-picker'),
		input = picker.querySelector('.qffb-picker-input'), dd = picker.querySelector('.qffb-dd');
	var selected = hidden.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);

	// restore the saved selection when the page is opened without one
	var params = new URLSearchParams(location.search);
	try {
		var saved = JSON.parse(localStorage.getItem(KEY) || 'null');
		if (!params.get('filter_user') && saved && saved.u) {
			params.set('filter_user', saved.u);
			saved.m ? params.set('filter_umode', saved.m) : params.delete('filter_umode');
			saved.x ? params.set('filter_uexclude', saved.x) : params.delete('filter_uexclude');
			params.delete('start');
			location.replace(location.pathname + '?' + params.toString());
			return;
		}
	} catch (e) {}

	function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]; }); }
	function render() {
		picker.querySelectorAll('.qffb-chip').forEach(function (c) { c.remove(); });
		selected.forEach(function (h, i) {
			var chip = document.createElement('span');
			chip.className = 'qffb-chip';
			chip.style.cssText = 'display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:12px;background:#e8eaf6;color:#1a237e;font-size:.95em;';
			chip.innerHTML = esc(h) + ' <a href="#" title="Remove" style="text-decoration:none;color:inherit;font-weight:bold;">&times;</a>';
			chip.querySelector('a').onclick = function (e) { e.preventDefault(); selected.splice(i, 1); render(); };
			picker.insertBefore(chip, input);
		});
		hidden.value = selected.join(',');
	}
	function add(h) {
		h = h.trim();
		if (h && selected.indexOf(h) < 0) selected.push(h);
		input.value = '';
		render();
		suggest();
		input.focus();
	}
	function suggest() {
		var t = input.value.trim().toLowerCase(), pre = [], mid = [], mode = form.filter_umode.value || 'question';
		qffbUsers.forEach(function (u) {
			if (selected.indexOf(u[0]) >= 0 || !u[1][mode]) return;
			var p = u[0].toLowerCase().indexOf(t);
			if (p === 0) pre.push(u); else if (p > 0) mid.push(u);
		});
		var byCount = function (a, b) { return b[1][mode] - a[1][mode] || a[0].localeCompare(b[0]); };
		var list = pre.sort(byCount).concat(mid.sort(byCount)).slice(0, 30);
		dd.innerHTML = list.map(function (u, i) {
			return '<div class="qffb-dd-item' + (i === 0 ? ' on' : '') + '" data-h="' + esc(u[0]) + '" style="padding:6px 10px;cursor:pointer;display:flex;justify-content:space-between;gap:10px;">'
				+ '<span>' + esc(u[0]) + '</span><span style="opacity:.6">' + u[1][mode] + '</span></div>';
		}).join('');
		dd.style.display = list.length && document.activeElement === input ? 'block' : 'none';
	}
	form.filter_umode.addEventListener('change', function () { input.focus(); suggest(); });
	function move(d) {
		var items = dd.querySelectorAll('.qffb-dd-item'), cur = dd.querySelector('.qffb-dd-item.on'), i = Array.prototype.indexOf.call(items, cur);
		if (!items.length) return;
		if (cur) cur.classList.remove('on');
		var next = items[Math.max(0, Math.min(items.length - 1, i + d))];
		next.classList.add('on');
		next.scrollIntoView({block: 'nearest'});
	}
	picker.addEventListener('click', function () { input.focus(); });
	input.addEventListener('focus', suggest);
	input.addEventListener('input', suggest);
	input.addEventListener('blur', function () { setTimeout(function () { dd.style.display = 'none'; }, 150); });
	input.addEventListener('keydown', function (e) {
		if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); move(e.key === 'ArrowDown' ? 1 : -1); }
		else if (e.key === 'Enter' || e.key === ',' || e.key === 'Tab') {
			var on = dd.style.display !== 'none' && dd.querySelector('.qffb-dd-item.on');
			if (on || input.value.trim()) { e.preventDefault(); add(on ? on.getAttribute('data-h') : input.value); }
			else if (e.key === 'Enter') { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); }
		} else if (e.key === 'Backspace' && !input.value && selected.length) { selected.pop(); render(); suggest(); }
	});
	dd.addEventListener('mousedown', function (e) {
		var item = e.target.closest('.qffb-dd-item');
		if (item) { e.preventDefault(); add(item.getAttribute('data-h')); }
	});
	form.addEventListener('submit', function () {
		if (input.value.trim()) add(input.value);
		try {
			if (selected.length) {
				localStorage.setItem(KEY, JSON.stringify({u: hidden.value, m: form.filter_umode.value, x: form.filter_uexclude.value}));
			} else {
				localStorage.removeItem(KEY);
			}
		} catch (e) {}
	});
	var clear = form.querySelector('.qffb-user-clear');
	if (clear) clear.addEventListener('click', function () { try { localStorage.removeItem(KEY); } catch (e) {} });
	render();
})();
</script>
JS;

				$html .= '<div style="margin-bottom:10px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">';
				$html .= '<span class="qffb-label" style="font-size:.82em;color:#666;font-weight:500;min-width:70px;">Sort:</span>';
				$p = $params;
				foreach ($sorts as $key => $s) {
					$p['sort'] = $key;
					if ($key === 'flags') unset($p['sort']);
					$on = ($currentSort ?: 'flags') === $key;
					$html .= '<a href="' . qa_path_html($basePath, $p) . '" class="qffb-btn' . ($on ? ' qffb-active' : '') . '" style="' . $btnStyle . ($on ? $activeStyle : '') . '">' . $s[0] . '</a>';
				}
				$html .= '</div>';
			}

			$html .= '</div>';
			// the removed exclude-users list kept its selection here; drop it so it cannot linger
			$html .= '<script>try{localStorage.removeItem("qa_flagged_exclude_users");}catch(e){}</script>';

			$this->output($html);

			// Fix pagination for admin/flagged only (uses cached count; user page computes its own)
			if ($isAdminFlagged && ($currentPublic || $currentType || $currentReason || $currentSort || array_intersect_key($params, $userFilters))) {
				$this->_flagged_filter_params = $params;
			}
		}

		qa_html_theme_base::main_parts($content);
	}

	function page_links()
	{
		// If on admin/flagged with filters, rebuild page_links with correct count and params
		if (qa_request() === 'admin/flagged' && isset($this->_flagged_filter_params) && !empty($this->_flagged_filter_params)) {
			$filterParams = $this->_flagged_filter_params;

			$where = "flagcount > 0 AND type IN ('Q', 'A', 'C')" . qa_filtertags_flagged_where($filterParams);

			$total = (int)qa_db_read_one_value(qa_db_query_sub("SELECT COUNT(*) FROM ^posts WHERE " . $where), true);
			$start = qa_get_start();
			$pageSize = (int)qa_opt('page_size_qs');

			$this->content['page_links'] = qa_html_page_links(
				qa_request(),
				$start,
				$pageSize,
				$total,
				2,
				$filterParams
			);
		}

		qa_html_theme_base::page_links();
	}
}
