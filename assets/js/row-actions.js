/**
 * Row actions that run without leaving the list: a link in a row of one of
 * core's list tables, sent to this copy's REST route (see
 * row-actions/run.js) with api-fetch, which carries the REST nonce and
 * renews it.
 *
 * Every plugin bundling a prefixed copy of the library loads this file under
 * its own handle, and answers its own links only (row-actions/listen.js):
 * its settings, and the flag that it is listening, are its entry in
 * `window.SugarCommerceColumns`, keyed by that handle.
 *
 * An action's `confirm` is asked in the page, with sugarcommerce/fields'
 * dialog (bundled from the sibling package at build time, its look in
 * this build's stylesheet).
 */

import apiFetch from '@wordpress/api-fetch';
import domReady from '@wordpress/dom-ready';

import '../../../fields/assets/css/dialog.css';
import { ask } from '../../../fields/assets/js/dialog/ask.js';

import { handleOf, listen } from './row-actions/listen';
import { question } from './row-actions/run';

// Read while the script runs. Once it has, document.currentScript is null.
const handle = handleOf( document.currentScript );

domReady( () => {
	listen( document, handle, {
		all: ( window.SugarCommerceColumns =
			window.SugarCommerceColumns || {} ),
		apiFetch,
		confirm: ( link, strings ) => ask( question( link, strings ) ),
		reload: () => window.location.reload(),
		later: ( callback, wait ) => window.setTimeout( callback, wait ),
	} );
} );
