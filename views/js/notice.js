/**
 * m4p_customerverify
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */
(function () {
  'use strict';

  function place(article) {
    var content = document.querySelector('#wrapper > .container');
    if (content) {
      content.insertBefore(article, content.firstChild);
      return;
    }
    container().appendChild(article);
  }

  function container() {
    var existing = document.querySelector('#notifications .container');
    if (existing) {
      return existing;
    }
    var aside = document.createElement('aside');
    aside.id = 'notifications';
    var inner = document.createElement('div');
    inner.className = 'container';
    aside.appendChild(inner);
    var anchor = document.getElementById('wrapper') || document.querySelector('main') || document.body;
    anchor.insertBefore(aside, anchor.firstChild);

    return inner;
  }

  var SVG = 'http://www.w3.org/2000/svg';

  // Success icon from the theme's sprite when it has one; Bootstrap themes show the alert without it.
  function icon() {
    if (!document.getElementById('i-circle-check')) {
      return null;
    }
    var svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('class', 'm4p-icon m4p-msg__icon');
    svg.setAttribute('width', '20');
    svg.setAttribute('height', '20');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    var use = document.createElementNS(SVG, 'use');
    use.setAttribute('href', '#i-circle-check');
    svg.appendChild(use);

    return svg;
  }

  function paragraph(className, text) {
    var p = document.createElement('p');
    p.className = className;
    p.textContent = text;

    return p;
  }

  function notice(data) {
    var box = document.createElement('div');
    box.className = 'alert alert-success m4p-msg m4p-msg--success m4p-cv-notice';
    box.setAttribute('role', 'status');
    var svg = icon();
    if (svg) {
      box.appendChild(svg);
    }
    var body = document.createElement('div');
    body.className = 'm4p-msg__body';
    if (data.title) {
      body.appendChild(paragraph('m4p-msg__title', data.title));
    }
    if (data.text) {
      body.appendChild(paragraph('m4p-msg__text', data.text));
    }
    box.appendChild(body);

    return box;
  }

  function show(notices) {
    for (var i = notices.length - 1; i >= 0; i--) {
      if (notices[i] && (notices[i].title || notices[i].text)) {
        place(notice(notices[i]));
      }
    }
  }

  function load() {
    var shop = window.prestashop;
    if (!shop || !shop.customer || !shop.customer.is_logged || !window.m4pCvNoticeUrl) {
      return;
    }
    var body = new URLSearchParams({ ajax: '1', token: shop.static_token || '' });
    fetch(window.m4pCvNoticeUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.json();
      })
      .then(function (data) {
        show(Array.isArray(data.notices) ? data.notices : []);
      })
      .catch(function (error) {
        console.warn('m4p_customerverify: notices not loaded', error);
      });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', load);
  } else {
    load();
  }
})();
