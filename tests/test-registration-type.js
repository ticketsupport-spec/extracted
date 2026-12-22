'use strict';
// Run with: node tests/test-registration-type.js
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync(path.join(__dirname, '../membership-manager-qr/includes/shortcodes.php'), 'utf8');
const handler = source.match(/id="mmgr_level" required onchange="([^"]+)"/)[1];
const fields = {
    partner_fields: { style: {} },
    mmgr_registration_sex_field: { style: {} },
    mmgr_registration_sex: { required: true, value: '' }
};
const document = { getElementById(id) { return fields[id]; } };
function select(value, isTgNb = false) {
    const option = { getAttribute(name) { return name === 'data-tg-nb' && isTgNb ? '1' : null; } };
    const select = { value, options: [option], selectedIndex: 0 };
    vm.runInNewContext(`(function() { ${handler} }).call(select);`, { document, select });
}

select('__mmgr_tg_nb__', true);
assert.strictEqual(fields.partner_fields.style.display, 'none');
assert.strictEqual(fields.mmgr_registration_sex_field.style.display, 'none');
assert.strictEqual(fields.mmgr_registration_sex.value, 'TG / NB');
assert.strictEqual(fields.mmgr_registration_sex.required, false);

select('Couple');
assert.strictEqual(fields.partner_fields.style.display, 'block');
assert.strictEqual(fields.mmgr_registration_sex_field.style.display, 'block');
assert.strictEqual(fields.mmgr_registration_sex.required, true);

select('Single Male');
assert.strictEqual(fields.partner_fields.style.display, 'none');
assert.strictEqual(fields.mmgr_registration_sex_field.style.display, 'block');
select('TG / NB', true);
assert.strictEqual(fields.mmgr_registration_sex_field.style.display, 'none');
assert.strictEqual(fields.mmgr_registration_sex.value, 'TG / NB');
console.log('Results: 11 passed');
