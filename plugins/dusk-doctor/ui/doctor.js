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
	function bars() {
		const root = $( '#dd-bars' );
		root.replaceChildren( el( 'strong', __( 'Events by day', 'dusk-doctor' ) ) );
		const chart = el( 'div', '' );
		const today = Date.parse( calendar.format( new Date() ) + 'T12:00:00Z' );
		const bins = Array.from( { length: 7 }, ( _, i ) => {
			const instant = new Date( today - ( 6 - i ) * 86400000 );
			const start = instant.toISOString().slice( 0, 10 );
			const label = instant.toLocaleDateString( dates.resolvedOptions().locale, { weekday: 'short', timeZone: 'UTC' } );
			return { start, label, count: rows.filter( r => r.day === start ).length };
		} );
		const max = Math.max( 1, ...bins.map( b => b.count ) );
		for ( const bin of bins ) {
			const button = el( 'button', '' );
			button.type = 'button';
			button.setAttribute( 'aria-pressed', String( day?.start === bin.start ) );
			const bar = el( 'i', '' );
			bar.style.height = 4 + bin.count / max * 58 + 'px';
			button.append( el( 'span', fmt( bin.count ) ), bar, el( 'span', bin.label ) );
			button.onclick = () => {
				day = day?.start === bin.start ? null : bin;
				chart.querySelectorAll( 'button' ).forEach( b => b.setAttribute( 'aria-pressed', String( !!day && b === button ) ) );
				render();
			};
			chart.append( button );
		}
		root.append( chart );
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
			const line = el( 'div', '' );
			line.className = 'dd-event';
			const title = el( 'strong', ( labels[ r.kind ] || r.kind ) + ( r.count > 1 ? ' × ' + fmt( r.count ) : '' ) );
			if ( errorKinds.includes( r.kind ) || r.kind === 'failed' ) title.className = 'dd-review';
			line.append( title, el( 'span', r.origin ), el( 'b', +r.metric || types.performance.includes( r.kind ) ? fmt( r.metric ) : '' ), el( 'time', dates.format( r.stamp * 1000 ) ) );
			stream.append( line );
		}
		if ( !shown.length ) stream.append( el( 'p', __( 'No matching events.', 'dusk-doctor' ) ) );
	}
	function route() {
		const links = all( 'nav a' );
		const active = links.find( a => a.hash === location.hash ) || links[ 0 ];
		section = active.hash.slice( 1 );
		day = null;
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
			state.textContent = __( 'Latest events', 'dusk-doctor' ) + ' · ' + '\u2066' + fmt( rows.length ) + ' / ' + fmt( 300 ) + '\u2069';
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
	$( '.dd-delete' ).onclick = () => window.confirm( __( 'Permanently erase all recorded events?', 'dusk-doctor' ) );
	$( 'form' ).onsubmit = event => { $( 'progress' ).hidden = event.submitter?.value === 'export'; };
	$( '#dd-search' ).oninput = filter.onchange = order.onchange = render;
	$( '#dd-refresh' ).onclick = () => location.reload();
	window.addEventListener( 'hashchange', () => { route(); $( 'h1' ).focus(); } );
	try { mode.value = localStorage.getItem( 'duskDoctorTheme' ) || 'auto'; } catch {}
	$( 'header' ).parentElement.dataset.mode = mode.value;
	mode.onchange = () => {
		$( 'header' ).parentElement.dataset.mode = mode.value;
		try { localStorage.setItem( 'duskDoctorTheme', mode.value ); } catch {}
	};
	route();
	reload();
	setInterval( () => {
		if ( !document.hidden && [ 'errors', 'activity', 'overview' ].includes( section ) ) reload();
	}, 15000 );
} )();
