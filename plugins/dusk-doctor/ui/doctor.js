( () => {
	const { __ } = wp.i18n;
	const { labels, api, nonce, ajax, locale, offset } = duskDoctor;
	const $ = s => document.querySelector( '#dd ' + s );
	const all = s => Array.from( document.querySelectorAll( '#dd ' + s ) );
	const state = $( '#dd-state' ), filter = $( '#dd-filter' ), order = $( '#dd-order' ), mode = $( '#dd-mode' );
	const errorKinds = [ 'fatal', 'warning', 'notice', 'javascript', 'database' ];
	const backupKinds = [ 'backup_create', 'backup_verify', 'backup_restore', 'backup_requested' ];
	const types = {
		errors: errorKinds, recovery: [ ...backupKinds, 'fatal', 'failed', 'hold', 'resume', 'accept' ], notifications: [ 'sent', 'unsent' ],
		conflicts: [ 'probe' ], performance: [ 'elapsed', 'duration', 'peak', 'slow' ],
		database: [ 'database', 'queries', 'duplicate', 'pattern', 'slow', 'duration' ],
		updates: [ ...backupKinds, 'installed', 'failed', 'finished', 'baseline', 'passed', 'checkpoint', 'rollback' ]
	};
	let rows = [], section, busy = false, day;
	let dates, numbers;
	try {
		dates = new Intl.DateTimeFormat( locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: offset } );
		numbers = new Intl.NumberFormat( locale );
	} catch {
		dates = new Intl.DateTimeFormat( undefined, { dateStyle: 'medium', timeStyle: 'short' } );
		numbers = new Intl.NumberFormat();
	}
	const fmt = n => numbers.format( n );
	const calendar = new Intl.DateTimeFormat( 'sv-SE', { timeZone: dates.resolvedOptions().timeZone } );
	const incident = $( '#dd-incident' );
	function summary() {
		if ( !incident ) return;
		const count = rows.filter( r => r.kind === incident.value ).length;
		$( '#dd-summary' ).textContent = __( 'Explain likely causes and safe next steps for these recent WordPress incidents.', 'dusk-doctor' ) + ' ' + labels[ incident.value ] + ' × ' + fmt( count );
	}
	if ( incident ) incident.onchange = summary;
	const el = ( tag, text ) => {
		const node = document.createElement( tag );
		node.textContent = text;
		return node;
	};
	const paths = {
		overview: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
		health: 'M2 12h5l3-9 4 18 3-9h5',
		diagnostics: 'M5 3H3v5a5 5 0 0 0 10 0V3h-2M8 13v2a6 6 0 0 0 12 0v-2m0 0a2.5 2.5 0 1 0 0-5 2.5 2.5 0 1 0 0 5',
		errors: 'M12 3 2 20h20L12 3ZM12 9v4m0 3v.4',
		database: 'M3 6a9 3 0 0 1 18 0 9 3 0 0 1-18 0v12a9 3 0 0 0 18 0V6M3 12a9 3 0 0 0 18 0',
		performance: 'M3 19a10 10 0 1 1 18 0H3Zm9-5 5-6M6 13h1m5-7v1m5 6h1',
		conflicts: 'M4 3h6v3a2 2 0 1 0 4 0V3h6v6h-2a3 3 0 1 0 0 6h2v6h-6v-2a2 2 0 1 0-4 0v2H4v-6h2a3 3 0 1 0 0-6H4z',
		updates: 'M12 2 3 6v5q0 7 9 11 9-4 9-11V6zM8 12l3 3 5-6',
		activity: 'M8 6h13M8 12h13M8 18h13M3 6h.5M3 12h.5M3 18h.5',
		recovery: 'M3 10a9 9 0 1 1 1 7M3 4v6h6M12 7v5l3 2',
		notifications: 'M4 17h16l-2-4V9a6 6 0 0 0-12 0v4zM10 20q2 2 4 0',
		settings: 'M4 7h8m4 0h4M4 17h4m4 0h8M12 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0M8 17a2 2 0 1 0 4 0 2 2 0 1 0-4 0',
		light: 'M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1 1m12 12 1 1M5 19l1-1M18 6l1-1M7 12a5 5 0 1 0 10 0 5 5 0 1 0-10 0',
		dark: 'M21 14A9 9 0 0 1 10 3a9 9 0 1 0 11 11Z',
		auto: 'M3 4h18v13H3zM12 17v3m-4 0h8',
		menu: 'M3 6h18M3 12h18M3 18h18',
		globe: 'M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0M2 12h20M12 2q-8 10 0 20 8-10 0-20',
		refresh: 'M21 4v6h-6M3 20v-6h6M4 9a9 9 0 0 1 17 1M3 14a9 9 0 0 0 17 1',
		filter: 'M3 5h18l-7 8v6l-4 2v-8z',
		arrow: 'M5 12h14m-6-6 6 6-6 6',
		php: 'M7 7l-5 5 5 5M17 7l5 5-5 5M14 4l-4 16',
		wordpress: 'M3 5h18v14H3zM3 10h18M7 7.5h.2m3 0h.2M8 10v9',
		memory: 'M5 5h14v14H5zM9 9h6v6H9zM9 2v3m6-3v3M9 19v3m6-3v3M2 9h3m-3 6h3m14-6h3m-3 6h3',
		check: 'M3 12a9 9 0 1 0 18 0 9 9 0 1 0-18 0M8 12l3 3 5-6',
		login: 'M11 4h9v16h-9M3 12h12m-5-5 5 5-5 5',
		info: 'M3 12a9 9 0 1 0 18 0 9 9 0 1 0-18 0M12 11v5m0-9v.5'
	};
	const svg = ( tag, attributes ) => {
		const node = document.createElementNS( 'http://www.w3.org/2000/svg', tag );
		for ( const [ key, value ] of Object.entries( attributes ) ) node.setAttribute( key, value );
		return node;
	};
	function icon( key ) {
		const node = svg( 'svg', { viewBox: '0 0 24 24', class: 'dd-icon', 'aria-hidden': true } );
		node.append( svg( 'path', { d: paths[ key ] || paths.info } ) );
		return node;
	}
	for ( const node of all( '[data-icon]' ) ) node.prepend( icon( node.dataset.icon === 'warning' ? 'errors' : node.dataset.icon ) );

	function bars() {
		const root = $( '#dd-bars' );
		const head = el( 'div', '' );
		head.className = 'dd-row';
		head.append( el( 'h2', __( 'Events by day', 'dusk-doctor' ) ), el( 'small', __( 'Last 7 days', 'dusk-doctor' ) ) );
		const chart = el( 'div', '' );
		chart.className = 'dd-chart';
		root.replaceChildren( head, chart );
		const today = Date.parse( calendar.format( new Date() ) + 'T12:00:00Z' );
		const bins = Array.from( { length: 7 }, ( _, i ) => {
			const instant = new Date( today - ( 6 - i ) * 86400000 );
			const start = instant.toISOString().slice( 0, 10 );
			const label = instant.toLocaleDateString( dates.resolvedOptions().locale, { weekday: 'short', timeZone: 'UTC' } );
			return { start, label, count: rows.filter( r => r.day === start ).length };
		} );
		const top = Math.max( 4, Math.ceil( Math.max( ...bins.map( b => b.count ) ) / 4 ) * 4 );
		const plot = svg( 'svg', { viewBox: '0 0 600 120', preserveAspectRatio: 'none', 'aria-hidden': true } );
		const shade = svg( 'linearGradient', { id: 'dd-shade', x1: 0, x2: 0, y1: 0, y2: 1 } );
		shade.append( svg( 'stop', { offset: 0, 'stop-color': '#8b5cf6', 'stop-opacity': .32 } ),
			svg( 'stop', { offset: 1, 'stop-color': '#8b5cf6', 'stop-opacity': .015 } ) );
		plot.append( shade );
		const y = i => 120 * ( 1 - bins[ i ].count / top );
		let curve = 'M0 ' + y( 0 );
		for ( let i = 1; i < 7; i++ ) {
			const x = i * 100;
			curve += ' C' + ( x - 56 ) + ' ' + y( i - 1 ) + ' ' + ( x - 44 ) + ' ' + y( i ) + ' ' + x + ' ' + y( i );
		}
		plot.append( svg( 'path', { d: curve + ' L600 120H0Z', fill: 'url(#dd-shade)' } ),
			svg( 'path', { d: curve, fill: 'none', stroke: 'var(--line)', 'stroke-width': 3, 'vector-effect': 'non-scaling-stroke' } ) );
		for ( let i = 0; i <= 4; i++ ) {
			const tick = el( 'small', fmt( top * ( 4 - i ) / 4 ) );
			tick.setAttribute( 'aria-hidden', 'true' );
			tick.style.top = ( i * 25 ) + '%';
			chart.append( tick );
		}
		chart.append( plot );
		bins.forEach( ( bin, i ) => {
			const button = el( 'button', '' );
			button.type = 'button';
			button.style.setProperty( '--x', ( i / 6 * 100 ) + '%' );
			button.style.setProperty( '--y', ( y( i ) / 1.2 ) + '%' );
			button.setAttribute( 'aria-pressed', String( day?.start === bin.start ) );
			const date = new Date( bin.start + 'T12:00:00Z' ).toLocaleDateString( dates.resolvedOptions().locale, { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC' } );
			button.setAttribute( 'aria-label', date + ' · ' + __( 'Events', 'dusk-doctor' ) + ' ' + fmt( bin.count ) );
			button.append( el( 'span', fmt( bin.count ) ), el( 'i', '' ), el( 'small', bin.label ) );
			for ( const child of button.children ) child.setAttribute( 'aria-hidden', 'true' );
			button.onclick = () => {
				day = day?.start === bin.start ? null : bin;
				chart.querySelectorAll( 'button' ).forEach( b => b.setAttribute( 'aria-pressed', String( !!day && b === button ) ) );
				render();
			};
			chart.append( button );
		} );
	}
	function render() {
		const stream = $( '#dd-stream' );
		stream.replaceChildren();
		const needle = $( '#dd-search' ).value.toLowerCase();
		let shown = rows.filter( r => ( !types[ section ] || types[ section ].includes( r.kind ) ) &&
			( !day || r.day === day.start ) );
		const selected = filter.value;
		filter.replaceChildren( new Option( __( 'All events', 'dusk-doctor' ), '' ) );
		for ( const k of new Set( shown.map( r => r.kind ) ) ) filter.add( new Option( labels[ k ] || k, k, false, k === selected ) );
		shown = shown.filter( r => ( !filter.value || filter.value === r.kind ) &&
			[ labels[ r.kind ], r.origin, r.kind ].join( ' ' ).toLowerCase().includes( needle ) );
		if ( order.selectedIndex ) shown.reverse();
		const grouped = new Map();
		for ( const r of shown ) {
			const id = section === 'errors' ? [ r.kind, r.origin, r.metric ].join( ':' ) : r.id;
			if ( grouped.has( id ) ) grouped.get( id ).count++;
			else grouped.set( id, { ...r, count: 1 } );
		}
		for ( const r of grouped.values() ) {
			if ( section === 'overview' && stream.childElementCount >= 5 ) break;
			const line = el( 'div', '' );
			line.className = 'dd-event';
			const title = el( 'strong', ( labels[ r.kind ] || r.kind ) + ( r.count > 1 ? ' × ' + fmt( r.count ) : '' ) );
			if ( errorKinds.includes( r.kind ) || r.kind === 'failed' ) title.className = 'dd-review';
			const badge = el( 'div', '' );
			const kind = title.className ? 'errors' : types.performance.includes( r.kind ) ? 'performance' :
				types.updates.includes( r.kind ) ? 'updates' : r.kind === 'wp_login' ? 'login' :
					r.kind.includes( 'plugin' ) ? 'conflicts' : r.kind === 'configuration' ? 'settings' : 'info';
			badge.className = 'dd-badge dd-' + kind;
			badge.append( icon( kind ) );
			line.append( badge, title, el( 'span', r.origin ), el( 'b', +r.metric || types.performance.includes( r.kind ) ? fmt( r.metric ) : '' ), el( 'time', dates.format( r.stamp * 1000 ) ) );
			stream.append( line );
		}
		const match = $( '#dd-match' );
		const message = needle || filter.value || day ? __( 'Matching events', 'dusk-doctor' ) + ' · ' + fmt( shown.length ) : '';
		if ( message !== match.textContent ) match.textContent = message;
		if ( !shown.length ) stream.append( el( 'p', __( 'No matching events.', 'dusk-doctor' ) ) );
	}
	const toggle = $( '#dd-menu' );
	const narrow = matchMedia( '(max-width: 1080px)' );
	function menu( open ) {
		toggle.setAttribute( 'aria-expanded', String( open ) );
		$( 'nav' ).hidden = narrow.matches && !open;
		if ( open ) $( 'nav a[aria-current=page]' )?.focus();
	}
	toggle.onclick = () => menu( toggle.getAttribute( 'aria-expanded' ) !== 'true' );
	narrow.addEventListener( 'change', () => menu( false ) );
	$( 'nav' ).onclick = e => {
		const link = e.target.closest( 'a' );
		if ( !link ) return;
		menu( false );
		if ( link.hash === location.hash ) $( 'h1' ).focus();
	};
	$( 'nav' ).onkeydown = e => {
		if ( e.key === 'Escape' && narrow.matches ) { menu( false ); toggle.focus(); }
	};
	function tools( open ) {
		$( '#dd-search-tools' ).hidden = !open;
		$( '#dd-tools' ).setAttribute( 'aria-expanded', String( open ) );
	}
	$( '#dd-tools' ).onclick = () => tools( $( '#dd-search-tools' ).hidden );
	function route() {
		menu( false );
		const links = all( 'nav a' );
		const active = links.find( a => a.hash === location.hash ) || links[ 0 ];
		section = active.hash.slice( 1 );
		day = null;
		tools( section !== 'overview' );
		filter.value = '';
		$( '#dd-search' ).value = '';
		for ( const link of links ) link.setAttribute( 'aria-current', link === active ? 'page' : 'false' );
		$( 'h1' ).textContent = active.textContent;
		for ( const panel of all( '[data-panel]' ) ) panel.hidden = !panel.dataset.panel.split( ' ' ).includes( section );
		bars();
		render();
	}
	async function reload() {
		if ( busy ) return;
		busy = true;
		$( 'progress' ).hidden = false;
		try {
			const res = await fetch( api, { headers: { 'X-WP-Nonce': nonce }, cache: 'no-store' } );
			if ( !res.ok ) throw Error();
			const report = await res.json();
			rows = report.events.map( r => ( { ...r, day: calendar.format( r.stamp * 1000 ) } ) );
			summary();
			const latest = __( 'Latest events', 'dusk-doctor' ) + ' · ' + '\u2066' + fmt( rows.length ) + ' / ' + fmt( 300 ) + '\u2069';
			if ( state.textContent !== latest ) state.textContent = latest;
			if ( !$( '#dd-bars' ).contains( document.activeElement ) ) bars();
			render();
		} catch {
			state.textContent = __( 'Could not load events. Check your session and REST access.', 'dusk-doctor' );
		} finally {
			busy = false;
			$( 'progress' ).hidden = true;
		}
	}
	async function probe( body ) {
		body.set( 'action', 'dusk_doctor_probe' );
		body.set( '_ajax_nonce', ajax );
		const response = await fetch( window.ajaxurl, { method: 'POST', body } );
		const json = await response.json();
		if ( !json.success ) throw Error();
		return json.data;
	}
	$( '#dd-probe' )?.addEventListener( 'click', async e => {
		const button = e.currentTarget;
		button.disabled = true;
		const input = new URLSearchParams();
		for ( const box of all( 'input:checked' ) ) input.append( 'skip[]', box.value );
		if ( $( '#dd-theme' )?.value ) input.set( 'theme', $( '#dd-theme' ).value );
		const item = el( 'li', input.getAll( 'skip[]' ).join( ', ' ) || __( 'Control', 'dusk-doctor' ) );
		$( '#dd-results' ).append( item );
		try {
			const ticket = await probe( input );
			const result = await probe( new URLSearchParams( { ticket } ) );
			item.append( ' → ' + result.theme + ' · ' + labels.probe + ' ' + fmt( result.active.length ) + ' · ' + labels.peak + ' ' + fmt( result.peak ) );
			reload();
		} catch {
			item.append( ' → ' + __( 'Test failed. Check the helper and server logs.', 'dusk-doctor' ) );
		} finally {
			button.disabled = false;
		}
	} );
	$( 'form' ).onkeydown = event => {
		if ( event.key === 'Enter' && event.target.matches( 'input[type=number]' ) ) {
			event.preventDefault();
			event.currentTarget.requestSubmit( $( 'button[value=settings]' ) );
		}
	};
	$( 'form' ).onsubmit = event => {
		const action = event.submitter?.value;
		if ( !action || event.submitter.closest( '[hidden]' ) || ( action === 'clear' && !window.confirm( __( 'Permanently erase all recorded events?', 'dusk-doctor' ) ) ) ) return false;
		$( '[name=confirm_clear]' ).value = action === 'clear' ? 'yes' : '';
		$( 'progress' ).hidden = action === 'export';
	};
	$( '#dd-search' ).oninput = filter.onchange = order.onchange = render;
	$( '#dd-refresh' ).onclick = () => location.reload();
	window.addEventListener( 'hashchange', () => { route(); $( 'h1' ).focus(); } );
	function setMode( value ) {
		const selected = [ 'auto', 'light', 'dark' ].includes( value ) ? value : 'auto';
		$( '.dd-header' ).parentElement.dataset.mode = selected;
		for ( const b of mode.children ) b.setAttribute( 'aria-pressed', String( b.dataset.icon === selected ) );
	}
	let initial;
	try { initial = localStorage.getItem( 'duskDoctorTheme' ); } catch {}
	setMode( initial );
	for ( const b of mode.children ) b.onclick = () => {
		setMode( b.dataset.icon );
		try { localStorage.setItem( 'duskDoctorTheme', b.dataset.icon ); } catch {}
	};
	route();
	reload();
	setInterval( () => {
		if ( !document.hidden && !$( '#dd-stream' ).contains( document.activeElement ) && [ 'errors', 'activity', 'overview' ].includes( section ) ) reload();
	}, 15000 );
} )();
