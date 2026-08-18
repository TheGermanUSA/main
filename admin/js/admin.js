(function () {
	'use strict';

	const cfg = window.SiteClonerAdmin || {};
	const form = document.getElementById('site-cloner-form');
	const startBtn = document.getElementById('site-cloner-start');
	const cancelBtn = document.getElementById('site-cloner-cancel');
	const statusRoot = document.getElementById('site-cloner-status');
	const messageEl = document.getElementById('site-cloner-message');
	const progressBar = document.getElementById('site-cloner-progress-bar');
	const importedEl = document.getElementById('site-cloner-imported');
	const failedEl = document.getElementById('site-cloner-failed');
	const setupEl = document.getElementById('site-cloner-setup');

	let busy = false;
	let loopTimer = null;

	function post(action, data) {
		const body = new URLSearchParams();
		body.set('action', action);
		body.set('nonce', cfg.nonce || '');

		Object.keys(data || {}).forEach(function (key) {
			body.set(key, data[key]);
		});

		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body.toString(),
		}).then(function (response) {
			return response.json();
		});
	}

	function setBusy(isBusy) {
		busy = isBusy;
		if (startBtn) {
			startBtn.disabled = isBusy;
		}
		if (cancelBtn) {
			cancelBtn.disabled = false;
		}
	}

	function escapeHtml(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function isActiveStatus(status) {
		return status === 'queued' || status === 'running' || status === 'finalizing';
	}

	function renderSetup(job) {
		if (!setupEl) {
			return;
		}

		if (!job || job.status !== 'completed') {
			setupEl.innerHTML =
				'<p class="description">Theme, homepage, menus, and stylesheet details appear when the clone finishes.</p>';
			return;
		}

		const blocks = [];

		if (job.theme && job.theme.slug) {
			const themeLinks = [];
			if (job.theme.themes) {
				themeLinks.push('<a href="' + escapeHtml(job.theme.themes) + '">Themes</a>');
			}
			if (job.theme.customize) {
				themeLinks.push('<a href="' + escapeHtml(job.theme.customize) + '">Customize</a>');
			}
			blocks.push(
				'<p><strong>Theme:</strong> ' +
					escapeHtml(job.theme.name || job.theme.slug) +
					(job.theme.activated ? ' (activated)' : '') +
					(themeLinks.length ? ' — ' + themeLinks.join(' · ') : '') +
					'</p>'
			);
		}

		if (job.menu_plugin && job.menu_plugin.name) {
			const menuLinks = [];
			if (job.menu_plugin.plugins_url) {
				menuLinks.push('<a href="' + escapeHtml(job.menu_plugin.plugins_url) + '">Plugins</a>');
			}
			if (job.menu_plugin.menus_url) {
				menuLinks.push('<a href="' + escapeHtml(job.menu_plugin.menus_url) + '">Menus</a>');
			}
			blocks.push(
				'<p><strong>Menu plugin:</strong> ' +
					escapeHtml(job.menu_plugin.name) +
					(job.menu_plugin.activated ? ' (activated)' : '') +
					(menuLinks.length ? ' — ' + menuLinks.join(' · ') : '') +
					'</p>'
			);
		}

		if (job.homepage && job.homepage.post_id) {
			const homeLinks = [];
			if (job.homepage.edit_link) {
				homeLinks.push('<a href="' + escapeHtml(job.homepage.edit_link) + '">Edit</a>');
			}
			if (job.homepage.view_link) {
				homeLinks.push(
					'<a href="' +
						escapeHtml(job.homepage.view_link) +
						'" target="_blank" rel="noopener noreferrer">View</a>'
				);
			}
			blocks.push(
				'<p><strong>Front page:</strong> ' +
					escapeHtml(job.homepage.title || 'Home') +
					(homeLinks.length ? ' — ' + homeLinks.join(' · ') : '') +
					'</p>'
			);
		}

		if (job.menus && job.menus.length) {
			const menuItems = job.menus
				.map(function (menu) {
					const loc = menu.location ? ' (location: ' + escapeHtml(menu.location) + ')' : '';
					const link = menu.edit_url
						? '<a href="' + escapeHtml(menu.edit_url) + '">' + escapeHtml(menu.name) + '</a>'
						: escapeHtml(menu.name);
					return '<li>' + link + loc + '</li>';
				})
				.join('');
			blocks.push('<p><strong>Menus:</strong></p><ul>' + menuItems + '</ul>');
		}

		if (job.stylesheet) {
			blocks.push(
				'<p><strong>Layout stylesheet:</strong> <a href="' +
					escapeHtml(job.stylesheet) +
					'" target="_blank" rel="noopener noreferrer">View CSS</a></p>'
			);
		}

		setupEl.innerHTML = blocks.length
			? blocks.join('')
			: '<p class="description">Clone finished, but no homepage/menu details were recorded.</p>';
	}

	function renderJob(job) {
		if (!job) {
			messageEl.textContent = 'No active job. Configure a URL and start cloning.';
			progressBar.style.width = '0%';
			document.getElementById('stat-status').textContent = '—';
			document.getElementById('stat-found').textContent = '0';
			document.getElementById('stat-imported').textContent = '0';
			document.getElementById('stat-assets').textContent = '0';
			document.getElementById('stat-menus').textContent = '0';
			document.getElementById('stat-errors').textContent = '0';
			document.getElementById('stat-queue').textContent = '0';
			document.getElementById('stat-home').textContent = '—';
			document.getElementById('stat-theme').textContent = '—';
			document.getElementById('stat-menu-plugin').textContent = '—';
			importedEl.innerHTML = '<p class="description">Imported pages will appear here.</p>';
			failedEl.innerHTML = '<p class="description">No errors yet.</p>';
			renderSetup(null);
			statusRoot.className = '';
			return;
		}

		const stats = job.stats || {};
		messageEl.textContent = job.message || '';
		progressBar.style.width = Math.max(0, Math.min(100, job.progress || 0)) + '%';
		document.getElementById('stat-status').textContent = job.status || '—';
		document.getElementById('stat-found').textContent = String(stats.pages_found || 0);
		document.getElementById('stat-imported').textContent = String(stats.pages_imported || 0);
		document.getElementById('stat-assets').textContent = String(stats.assets_saved || 0);
		document.getElementById('stat-menus').textContent = String(stats.menus || (job.menus ? job.menus.length : 0));
		document.getElementById('stat-errors').textContent = String(stats.errors || 0);
		document.getElementById('stat-queue').textContent = String(job.queue || 0);
		document.getElementById('stat-home').textContent =
			job.homepage && job.homepage.post_id ? job.homepage.title || 'Set' : stats.homepage_set ? 'Set' : '—';
		document.getElementById('stat-theme').textContent =
			job.theme && job.theme.name ? job.theme.name : stats.theme ? 'Created' : '—';
		document.getElementById('stat-menu-plugin').textContent =
			job.menu_plugin && job.menu_plugin.activated
				? 'Active'
				: stats.menu_plugin
					? 'Created'
					: '—';
		statusRoot.className = 'site-cloner-status-' + (job.status || '');

		renderSetup(job);

		if (job.imported && job.imported.length) {
			const rows = job.imported
				.map(function (item) {
					const title = escapeHtml(item.title || item.url);
					const edit = item.edit_link
						? '<a href="' + escapeHtml(item.edit_link) + '">Edit</a>'
						: '';
					const view = item.view_link
						? '<a href="' +
						  escapeHtml(item.view_link) +
						  '" target="_blank" rel="noopener noreferrer">View</a>'
						: '';
					return (
						'<tr><td>' +
						title +
						'</td><td><code>' +
						escapeHtml(item.url) +
						'</code></td><td>' +
						[edit, view].filter(Boolean).join(' · ') +
						'</td></tr>'
					);
				})
				.join('');

			importedEl.innerHTML =
				'<table><thead><tr><th>Title</th><th>Source URL</th><th>Actions</th></tr></thead><tbody>' +
				rows +
				'</tbody></table>';
		} else {
			importedEl.innerHTML = '<p class="description">Imported pages will appear here.</p>';
		}

		if (job.failed && job.failed.length) {
			failedEl.innerHTML =
				'<ul class="site-cloner-error">' +
				job.failed
					.map(function (item) {
						return (
							'<li><code>' +
							escapeHtml(item.url) +
							'</code> — ' +
							escapeHtml(item.error) +
							'</li>'
						);
					})
					.join('') +
				'</ul>';
		} else {
			failedEl.innerHTML = '<p class="description">No errors yet.</p>';
		}
	}

	function stopLoop() {
		if (loopTimer) {
			clearTimeout(loopTimer);
			loopTimer = null;
		}
	}

	function processLoop() {
		stopLoop();
		post('site_cloner_process', {})
			.then(function (payload) {
				if (!payload || !payload.success) {
					setBusy(false);
					messageEl.textContent =
						(payload && payload.data && payload.data.message) ||
						(cfg.i18n && cfg.i18n.failed) ||
						'Clone failed.';
					return;
				}

				const job = payload.data.job;
				renderJob(job);

				if (job && isActiveStatus(job.status)) {
					loopTimer = setTimeout(processLoop, 400);
				} else {
					setBusy(false);
				}
			})
			.catch(function () {
				setBusy(false);
				messageEl.textContent = (cfg.i18n && cfg.i18n.failed) || 'Clone failed.';
			});
	}

	if (form) {
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			if (busy) {
				return;
			}

			if (cfg.i18n && cfg.i18n.confirm && !window.confirm(cfg.i18n.confirm)) {
				return;
			}

			const url = document.getElementById('site-cloner-url').value.trim();
			const depth = document.getElementById('site-cloner-depth').value;
			const sameHost = document.getElementById('site-cloner-same-host').checked ? '1' : '0';

			setBusy(true);
			messageEl.textContent = (cfg.i18n && cfg.i18n.starting) || 'Starting clone…';

			post('site_cloner_start', {
				url: url,
				depth: depth,
				same_host: sameHost,
			})
				.then(function (payload) {
					if (!payload || !payload.success) {
						setBusy(false);
						messageEl.textContent =
							(payload && payload.data && payload.data.message) ||
							'Could not start clone.';
						return;
					}

					renderJob(payload.data.job);
					processLoop();
				})
				.catch(function () {
					setBusy(false);
					messageEl.textContent = 'Could not start clone.';
				});
		});
	}

	if (cancelBtn) {
		cancelBtn.addEventListener('click', function () {
			stopLoop();
			post('site_cloner_cancel', {}).then(function (payload) {
				setBusy(false);
				renderJob(payload && payload.data ? payload.data.job : null);
				if (!payload || !payload.data || !payload.data.job) {
					messageEl.textContent = (cfg.i18n && cfg.i18n.cancelled) || 'Clone cancelled.';
				}
			});
		});
	}

	if (statusRoot && statusRoot.getAttribute('data-has-job') === '1') {
		post('site_cloner_status', {}).then(function (payload) {
			if (!payload || !payload.success || !payload.data.job) {
				return;
			}
			const job = payload.data.job;
			renderJob(job);
			if (isActiveStatus(job.status)) {
				setBusy(true);
				processLoop();
			}
		});
	}
})();
