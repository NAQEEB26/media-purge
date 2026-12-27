/* Disposable regression test for the real admin.js boot entry point. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'admin.js'), 'utf8');

function verifyBoot(hasRoot, localized) {
  const document = {};
  const enteredDashboard = new Error('dashboard render reached');
  let renders = 0;
  function jQuery(selector) {
    if (selector === document) {
      return { ready(callback) { callback(); } };
    }
    if (selector === '#wpmp-root') {
      return {
        length: hasRoot ? 1 : 0,
        html() {
          renders++;
          // Stop at the first real dashboard render; network calls are not needed.
          throw enteredDashboard;
        }
      };
    }
    if (selector === '<span>' && hasRoot) {
      return { text(value) { return { html() { return String(value); } }; } };
    }
    throw new Error('Unexpected UI work before dashboard render: ' + selector);
  }
  const context = { document, jQuery };
  if (localized) context.wpmpAdmin = { strings: {}, wizardSeen: false };
  if (hasRoot && localized) {
    assert.throws(() => vm.runInNewContext(source, context), error => error === enteredDashboard);
    assert.equal(renders, 1, 'Dashboard must still initialize');
  } else {
    assert.doesNotThrow(() => vm.runInNewContext(source, context));
    assert.equal(renders, 0, 'Consent/non-dashboard pages must not initialize the dashboard or wizard');
  }
}

verifyBoot(false, true); // Freemius consent page shares the localized script settings.
verifyBoot(true, true);  // Media Purge dashboard after Skip or connection.
verifyBoot(false, false);
console.log('Media Purge admin boot scope regression passed.');
