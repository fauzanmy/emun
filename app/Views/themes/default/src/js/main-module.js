import { domReady } from './utils/dom-ready.js';

domReady(async () => {
	await import('./features/theme-toggles.js');
	await import('./components/toggle.js');
	await import('./components/toggle.js');
});