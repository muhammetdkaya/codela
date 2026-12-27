/** Line icons, 24x24, drawn for the panel prototype. */
const paths = {
	out: 'M8 7h9v9M17 7 7 17',
	store: 'M3 10v10q0 1 1 1h16q1 0 1-1V10M8 21v-6h5v6M4 3h16l2 5a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0a2.5 3 0 0 1-5 0L4 3Z',
	grid: 'M3 4q0-1 1-1h5q1 0 1 1v5q0 1-1 1H4q-1 0-1-1zM14 4q0-1 1-1h5q1 0 1 1v5q0 1-1 1h-5q-1 0-1-1zM3 15q0-1 1-1h5q1 0 1 1v5q0 1-1 1H4q-1 0-1-1zM14 15q0-1 1-1h5q1 0 1 1v5q0 1-1 1h-5q-1 0-1-1z',
	bag: 'M4 7.5h16l1 12q0 2-2 2H5q-2 0-2-2zM8 10V6a4 4 0 018 0v4',
	box: 'M3 7 12 2l9 5v10l-9 5-9-5zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5',
	barcode: 'M3 6V4q0-1 1-1h2M18 3h2q1 0 1 1v2M21 18v2q0 1-1 1h-2M6 21H4q-1 0-1-1v-2M7 7v10M10 7v10M13 7v7M16 7v10',
	truck: 'M2 17V6q0-2 2-2h10v13H8m-4 0H2m12-9h4l4 5v4h-2m-6 0h2M4 17a2.2 2.2 0 1 0 4.4 0 2.2 2.2 0 1 0-4.4 0M16 17a2.2 2.2 0 1 0 4.4 0 2.2 2.2 0 1 0-4.4 0',
	card: 'M4 5h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2zM2 10h20m-16 5h5',
	eye: 'M2 12q10-15 20 0-10 15-20 0ZM9 12a3 3 0 1 0 6 0 3 3 0 1 0-6 0',
	check: 'm5 12 4 4 10-10',
	next: 'm9 6 6 6-6 6',
	down: 'm6 9 6 6 6-6',
	arrowup: 'M12 19V5M6 11l6-6 6 6',
	arrowdown: 'M12 5v14M6 13l6 6 6-6',
	plus: 'M12 4v16M4 12h16',
	minus: 'M5 12h14',
	people: 'M2 20v-1a7 5 0 0 1 14 0v1M5 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0M17 4a4 4 0 0 1 0 7m1 4q4 1 4 5',
	question: 'M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0M9 9a3 3 0 1 1 5 2c-1 1-2 1-2 3m0 3v.2',
	phone: 'M7 2h10q2 0 2 2v16q0 2-2 2H7q-2 0-2-2V4q0-2 2-2ZM10 18h4',
	tag: 'M3 3h9l9 9a1.3 1.3 0 0 1 0 2l-7 7a1.3 1.3 0 0 1-2 0l-9-9ZM7 7a1.2 1.2 0 1 0 2.4 0 1.2 1.2 0 1 0-2.4 0',
	bank: 'M2 9 12 3l10 6H2zm3 3v6m5-6v6m4-6v6m5-6v6M2 21h20',
	edit: 'm4 15 12-12a2 2 0 0 1 3 0l2 2a2 2 0 0 1 0 3L9 20l-6 1zM14 5l5 5',
	more: 'M4 12h.15m7.8 0h.15m7.8 0h.15M4 11.1a.9.9 0 1 0 .01 0m8 0a.9.9 0 1 0 .01 0m8 0a.9.9 0 1 0 .01 0',
	copy: 'M9 8h10q2 0 2 2v10q0 2-2 2H9q-2 0-2-2V10q0-2 2-2M3 16V4q0-2 2-2h10',
	clock: 'M2 12a10 10 0 1 1 20 0 10 10 0 0 1-20 0M12 6v6l4 2',
	camera: 'M3 6h4l2-3h6l2 3h4q1 0 1 2v10q0 2-2 2H4q-2 0-2-2V8q0-2 1-2ZM8 13a4 4 0 1 0 8 0 4 4 0 1 0-8 0',
	image: 'M5 3h14q2 0 2 2v14q0 2-2 2H5q-2 0-2-2V5q0-2 2-2M3 17l6-6 4 4 3-3 5 5M15 7a1 1 0 1 0 0 2 1 1 0 1 0 0-2',
	map: 'M20 10q0 5-8 12-8-7-8-12a8 8 0 1 1 16 0ZM9 10a3 3 0 1 0 6 0 3 3 0 1 0-6 0',
	call: 'M5 3h3.5l2 5-2.5 1.8a12 12 0 0 0 6.2 6.2L16 13.5l5 2V19q0 2-2 2A16 16 0 0 1 3 5q0-2 2-2Z',
	tools: 'M7 4.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5M17 4.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5M7 14.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5M17 14.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5',
	undo: 'M3 9h11a7 7 0 0 1 0 14M9 3 3 9l6 6',
	list: 'M9 6h12M9 12h12M9 18h12M4 5.2v1.6M4 11.2v1.6M4 17.2v1.6',
	message: 'M4 4h16q2 0 2 2v10q0 2-2 2h-9l-5 4v-4H4q-2 0-2-2V6q0-2 2-2Z',
	mail: 'M4 5h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2ZM2.5 6.5 12 13l9.5-6.5',
	trash: 'M4 7h16M10 11v6m4-6v6M6 7l1 13q.1 1 1 1h8q.9 0 1-1l1-13M9 7V4h6v3',
	filter: 'M3 5h18l-7 8.4V19l-4 2v-7.6z',
	alert: 'M10.3 4 2.5 18q-.8 2 1.5 2h16q2.3 0 1.5-2L13.7 4q-1.7-2.6-3.4 0M12 9v4.5M12 17v.1',
	flow: 'M3 5q0-1 1-1h5q1 0 1 1v4q0 1-1 1H4q-1 0-1-1zM14 15q0-1 1-1h5q1 0 1 1v4q0 1-1 1h-5q-1 0-1-1zM6.5 10v3q0 3 3 3H14',
	x: 'M6 6l12 12M18 6 6 18',
	home: '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">  <path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/>  <path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
};
const brand = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="170 170 680 680" aria-hidden="true"> <path d="M705 359 A246 246 0 1 0 705 665" fill="none" stroke="currentColor" stroke-width="102" stroke-linecap="round"/> <circle cx="756" cy="512" r="58" fill="#F59E0B"/></svg>';
const back = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>';

export function icon( name, size = 22 ) {
	const svg = name === 'brand' ? brand : name === 'back' ? back : `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="${ paths[ name ] || '' }"/></svg>`;
	return `<span class="icon" style="--i:${ size }px" aria-hidden="true">${ svg }</span>`;
}
