/**
 * MandiUpdate — search suggestions.
 *
 * Small and dependency-free: a debounced fetch against the site's own
 * /api/suggest endpoint (never the government API), with keyboard support.
 * If JavaScript is unavailable the form still submits to /search/ normally.
 */
(function () {
  'use strict';

  var input = document.getElementById('site-search');
  var box = document.getElementById('search-suggestions');
  if (!input || !box) {
    return;
  }

  var timer = null;
  var controller = null;
  var activeIndex = -1;

  function hide() {
    box.hidden = true;
    box.innerHTML = '';
    activeIndex = -1;
  }

  function render(results) {
    if (!results.length) {
      hide();
      return;
    }

    box.innerHTML = results.map(function (item) {
      return '<a href="' + item.url + '"><span>' + escapeHtml(item.label) +
             '</span><span class="s-context">' + escapeHtml(item.context || '') + '</span></a>';
    }).join('');
    box.hidden = false;
    activeIndex = -1;
  }

  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function lookup(term) {
    if (controller) {
      controller.abort();
    }
    controller = new AbortController();

    fetch('/api/suggest?q=' + encodeURIComponent(term), { signal: controller.signal })
      .then(function (response) { return response.ok ? response.json() : { results: [] }; })
      .then(function (data) { render(data.results || []); })
      .catch(function () { /* aborted or offline — leave the box as it is */ });
  }

  input.addEventListener('input', function () {
    var term = input.value.trim();
    window.clearTimeout(timer);

    if (term.length < 2) {
      hide();
      return;
    }

    timer = window.setTimeout(function () { lookup(term); }, 180);
  });

  input.addEventListener('keydown', function (event) {
    var items = box.querySelectorAll('a');
    if (box.hidden || !items.length) {
      return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      activeIndex += event.key === 'ArrowDown' ? 1 : -1;
      if (activeIndex < 0) { activeIndex = items.length - 1; }
      if (activeIndex >= items.length) { activeIndex = 0; }

      items.forEach(function (item, index) {
        item.classList.toggle('is-active', index === activeIndex);
      });
    } else if (event.key === 'Enter' && activeIndex >= 0) {
      event.preventDefault();
      window.location.href = items[activeIndex].getAttribute('href');
    } else if (event.key === 'Escape') {
      hide();
    }
  });

  document.addEventListener('click', function (event) {
    if (!box.contains(event.target) && event.target !== input) {
      hide();
    }
  });
})();
