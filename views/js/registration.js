/**
 * m4p_customerverify
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *
 * Shows the fields of the chosen account type. A theme can mark any block with
 * data-m4p-account-type-only="company|private"; without marks the company, NIP and
 * social title fields are found by name.
 */
(function () {
  'use strict';

  var config = window.m4pAccountType;
  var ONLY = {company: ['company', 'siret'], private: ['id_gender']};
  var REQUIRED = {company: ['company', 'siret'], private: []};

  function box(input) {
    return input.closest('[data-m4p-account-type-only], .mb-3, .form-group') || input.parentElement;
  }

  function blocks(form, type) {
    var marked = Array.prototype.slice.call(form.querySelectorAll('[data-m4p-account-type-only="' + type + '"]'));
    ONLY[type].forEach(function (name) {
      var input = form.querySelector('[name="' + name + '"]');
      if (input && marked.indexOf(box(input)) === -1 && !input.closest('[data-m4p-account-type-only]')) {
        marked.push(box(input));
      }
    });

    return marked;
  }

  function show(block, visible, type) {
    block.hidden = !visible;
    block.querySelectorAll('input, select, textarea').forEach(function (input) {
      if (!visible) {
        if (input.required) {
          input.dataset.m4pRequired = '1';
        }
        input.required = false;
      } else {
        input.required = Boolean(input.dataset.m4pRequired) || REQUIRED[type].indexOf(input.name) !== -1;
      }
    });
  }

  function apply(form, type) {
    var texts = config.types[type];
    Object.keys(ONLY).forEach(function (other) {
      blocks(form, other).forEach(function (block) {
        show(block, other === type, other);
      });
    });
    if (!texts) {
      return;
    }
    form.querySelectorAll('[data-m4p-account-type-note]').forEach(function (note) {
      note.textContent = texts.email_note;
    });
    var submit = form.querySelector('[data-m4p-account-type-submit]') || form.querySelector('button[type="submit"]');
    if (submit) {
      submit.textContent = texts.submit;
    }
  }

  function init() {
    var radios = document.querySelectorAll('input[type="radio"][name="' + config.field + '"]');
    radios.forEach(function (radio) {
      radio.addEventListener('change', function () {
        if (radio.checked) {
          apply(radio.form, radio.value);
        }
      });
    });

    var current = document.querySelector('[name="' + config.field + '"]:checked, input[type="hidden"][name="' + config.field + '"]');
    if (current && current.form) {
      apply(current.form, current.value);
    }
  }

  if (!config) {
    return;
  }
  // Themes may load the script after DOMContentLoaded (delayed bundles).
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
