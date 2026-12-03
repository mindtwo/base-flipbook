/*!
 * mindtwo flipbook viewer – MIT License – https://github.com/mindtwo/base-flipbook
 * Platform-independent viewer for Statamic, WordPress, TYPO3 and static pages.
 * Needs StPageFlip (MIT, global "St"), which is part of the bundle.
 *
 * Markup (rendered by the platform package, see Mindtwo\Flipbook\Html):
 *   <div class="mt-flipbook" data-flipbook-src="/path/flipbook.json"
 *        data-pdf="/path/file.pdf" data-pdf-size="2.6 MB" data-title="Title">
 *     <div class="mt-flipbook__header">…title and download link…</div>
 *     <section class="mt-flipbook__text" data-flipbook-text hidden>…text version…</section>
 *   </div>
 * Without the header and the text version, the viewer builds them from the data attributes
 * and the manifest.
 *
 * Labels follow the closest lang attribute (de or en). Paths in flipbook.json are
 * relative to the JSON file.
 */
(function () {
  'use strict';

  // Loaded twice (e.g. by a platform package and a theme): the first copy runs the page alone,
  // otherwise both would build a viewer into every flipbook
  if (window.MtFlipbook) return;

  var ICONS = {
    prev: '<path d="M14.5 6l-6 6 6 6"/>',
    next: '<path d="M9.5 6l6 6-6 6"/>',
    text: '<path d="M7 4h7l4 4v12H7z"/><path d="M14 4v4h4M10 12h5M10 15.5h5"/>',
    fullscreen: '<path d="M4 9V5a1 1 0 0 1 1-1h4M15 4h4a1 1 0 0 1 1 1v4M20 15v4a1 1 0 0 1-1 1h-4M9 20H5a1 1 0 0 1-1-1v-4"/>',
    download: '<path d="M12 4v11M7.5 10.5L12 15l4.5-4.5M5 19h14"/>'
  };

  var LABELS = {
    de: {
      toolbar: 'Flipbook-Steuerung',
      stage: 'Blätteransicht. Mit den Pfeiltasten blättern.',
      prev: 'Vorherige Seite',
      next: 'Nächste Seite',
      goto: 'Gehe zu Seite',
      text: 'Textversion',
      fullscreen: 'Vollbild',
      downloadLong: 'PDF herunterladen',
      page: 'Seite',
      pages: 'Seiten',
      and: 'und',
      of: 'von',
      noText: 'Diese Seite enthält keinen Text.',
      error: 'Das Flipbook konnte nicht geladen werden.'
    },
    en: {
      toolbar: 'Flipbook controls',
      stage: 'Flipbook. Use the arrow keys to turn pages.',
      prev: 'Previous page',
      next: 'Next page',
      goto: 'Go to page',
      text: 'Text version',
      fullscreen: 'Full screen',
      downloadLong: 'Download PDF',
      page: 'Page',
      pages: 'Pages',
      and: 'and',
      of: 'of',
      noText: 'This page contains no text.',
      error: 'The flipbook could not be loaded.'
    }
  };

  function labelsFor(root) {
    var holder = root.closest('[lang]');
    var lang = ((holder && holder.getAttribute('lang')) || 'de').slice(0, 2).toLowerCase();
    return LABELS[lang] || LABELS.en;
  }

  function icon(name) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + ICONS[name] + '</svg>';
  }

  function el(tag, attrs, html) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
    if (html != null) node.innerHTML = html;
    return node;
  }

  function resolve(base, path) {
    return new URL(path, new URL(base, location.href)).href;
  }

  function isDisabled(button) {
    return button.getAttribute('aria-disabled') === 'true';
  }

  function escapeRegExp(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  var SELECTOR = '.mt-flipbook[data-flipbook-src]';
  var instanceCount = 0;
  var instances = [];

  // Gives root an id unless it has one. The id follows the document order, so a node that a
  // framework re-renders without the id gets the same one again: its options and deep links stay.
  function ensureId(root) {
    if (root.id) return root.id;
    var id = 'mt-flipbook-' + (Array.prototype.indexOf.call(document.querySelectorAll(SELECTOR), root) + 1);
    var taken = document.getElementById(id);
    root.id = taken && taken !== root ? id + '-' + (++instanceCount) : id;
    return root.id;
  }

  function Flipbook(root, options) {
    this.root = root;
    this.options = options || {};
    this.labels = Object.assign({}, labelsFor(root), this.options.labels || {});
    this.id = ensureId(root);
    // First flipbook on a page gets short deep links (#seite-12), others use their id. The document
    // order decides, not a counter, so this also holds after navigating in a single-page app.
    var first = document.querySelector(SELECTOR) === root;
    this.hashKey = root.dataset.hashKey || (first ? 'seite' : this.id + '-seite');
    this.reduceMotion = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.cleanup = [];
  }

  Flipbook.prototype.load = function () {
    var self = this;
    var src = this.root.dataset.flipbookSrc;
    this.root.classList.add('is-loading');
    return fetch(src, { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (data) {
        if (self.destroyed) return;
        data.pages.forEach(function (p) {
          p.src = resolve(src, p.src);
          p.srcset = p.srcset ? p.srcset.split(',').map(function (part) {
            var bits = part.trim().split(/\s+/);
            return resolve(src, bits[0]) + (bits[1] ? ' ' + bits[1] : '');
          }).join(', ') : '';
        });
        self.data = data;
        self.build();
      })
      .catch(function (err) {
        if (self.destroyed) return;
        var header = self.header(self.root.dataset.title || '');
        self.root.classList.remove('is-loading');
        self.root.classList.add('has-error');
        self.root.insertBefore(el('p', { 'class': 'mt-flipbook__error', role: 'alert' }, self.labels.error), header.nextSibling);
        if (window.console) console.error('[flipbook]', err);
      });
  };

  // Header with title and download link: rendered by Mindtwo\Flipbook\Html, built here otherwise
  Flipbook.prototype.header = function (title) {
    var root = this.root;
    var header = root.querySelector(':scope > .mt-flipbook__header');
    if (!header) {
      header = el('div', { 'class': 'mt-flipbook__header' });
      if (title) header.appendChild(el('p', { 'class': 'mt-flipbook__title' })).textContent = title;
      if (root.dataset.pdf) {
        var a = el('a', { 'class': 'mt-flipbook__download', href: root.dataset.pdf, download: '' },
          icon('download') + '<span class="mt-flipbook__download-label"></span><span class="mt-flipbook__download-size"></span>');
        a.children[1].textContent = this.labels.downloadLong;
        a.children[2].textContent = root.dataset.pdfSize || '';
        header.appendChild(a);
      }
    }
    return root.insertBefore(header, root.firstChild);
  };

  Flipbook.prototype.build = function () {
    var self = this, L = this.labels, data = this.data, root = this.root;
    var count = this.count = data.pages.length;
    var header = this.header(root.dataset.title || data.title || '');

    // Stage with the book and side arrows (mouse/touch; keyboard users use the toolbar)
    var stage = this.stage = el('div', { 'class': 'mt-flipbook__stage', tabindex: '0', role: 'region', 'aria-label': L.stage });
    var wrap = el('div', { 'class': 'mt-flipbook__book-wrap' });
    var book = el('div', { 'class': 'mt-flipbook__book', 'aria-hidden': 'true' });
    wrap.appendChild(book); stage.appendChild(wrap);
    wrap.style.setProperty('--mt-flipbook-ratio', (2 * data.width / data.height).toFixed(3));
    this.sidePrev = el('button', { type: 'button', 'class': 'mt-flipbook__side mt-flipbook__side--prev', tabindex: '-1', 'aria-hidden': 'true' }, icon('prev'));
    this.sideNext = el('button', { type: 'button', 'class': 'mt-flipbook__side mt-flipbook__side--next', tabindex: '-1', 'aria-hidden': 'true' }, icon('next'));
    stage.appendChild(this.sidePrev); stage.appendChild(this.sideNext);

    // Floating toolbar
    var bar = el('div', { 'class': 'mt-flipbook__controls', role: 'group', 'aria-label': L.toolbar });
    this.prevBtn = el('button', { type: 'button', 'class': 'mt-flipbook__btn', 'aria-label': L.prev, 'data-tip': L.prev }, icon('prev'));
    this.nextBtn = el('button', { type: 'button', 'class': 'mt-flipbook__btn', 'aria-label': L.next, 'data-tip': L.next }, icon('next'));
    var gotoLabel = el('label', { 'class': 'mt-flipbook__goto' });
    gotoLabel.appendChild(el('span', { 'class': 'mt-flipbook__sr' })).textContent = L.goto;
    this.gotoInput = el('input', { type: 'text', inputmode: 'numeric', pattern: '[0-9]*', autocomplete: 'off', size: '3' });
    gotoLabel.appendChild(this.gotoInput);
    gotoLabel.appendChild(el('span', { 'class': 'mt-flipbook__count', 'aria-hidden': 'true' })).textContent = '/ ' + count;
    bar.appendChild(this.prevBtn); bar.appendChild(gotoLabel); bar.appendChild(this.nextBtn);
    bar.appendChild(el('span', { 'class': 'mt-flipbook__divider', 'aria-hidden': 'true' }));

    this.textSection = root.querySelector('[data-flipbook-text]') || this.buildTextSection();
    this.textSection.id = this.textSection.id || this.id + '-text';
    this.textBtn = el('button', { type: 'button', 'class': 'mt-flipbook__btn', 'aria-pressed': 'false', 'aria-controls': this.textSection.id, 'aria-label': L.text, 'data-tip': L.text }, icon('text'));
    bar.appendChild(this.textBtn);

    if (root.requestFullscreen) {
      this.fsBtn = el('button', { type: 'button', 'class': 'mt-flipbook__btn', 'aria-pressed': 'false', 'aria-label': L.fullscreen, 'data-tip': L.fullscreen }, icon('fullscreen'));
      bar.appendChild(this.fsBtn);
    }

    // Reading progress
    var progress = el('div', { 'class': 'mt-flipbook__progress', 'aria-hidden': 'true' });
    this.progressBar = progress.appendChild(el('span'));

    data.pages.forEach(function (p) {
      var page = el('div', { 'class': 'mt-flipbook__page' });
      page.dataset.density = (p.number === 1 || p.number === count) ? 'hard' : 'soft';
      var img = el('img', { alt: '', decoding: 'async', sizes: '(max-width: 640px) 100vw, 50vw' });
      img.dataset.src = p.src; img.dataset.srcset = p.srcset;
      page.appendChild(img);
      book.appendChild(page);
    });
    this.imgs = book.querySelectorAll('img');

    this.status = el('p', { 'class': 'mt-flipbook__sr', 'aria-live': 'polite' });

    var frag = document.createDocumentFragment();
    [stage, bar, progress, this.status].forEach(function (n) { frag.appendChild(n); });
    root.insertBefore(frag, header.nextSibling);
    root.appendChild(this.textSection);

    // StPageFlip
    var start = this.pageFromHash() || 1;
    this.preload(start - 1);
    this.pageFlip = new St.PageFlip(book, {
      width: data.width,
      height: data.height,
      size: 'stretch',
      minWidth: 300, maxWidth: 2000, minHeight: Math.round(300 * data.height / data.width), maxHeight: 2500,
      showCover: true,
      usePortrait: true,
      maxShadowOpacity: 0.4,
      flippingTime: this.reduceMotion ? 1 : 700,
      startPage: start - 1,
      autoSize: true
    });
    this.pageFlip.loadFromHTML(book.querySelectorAll('.mt-flipbook__page'));

    this.pageFlip.on('flip', function () { self.update(true); });
    this.pageFlip.on('changeOrientation', function () { self.update(false); });

    // aria-disabled instead of disabled keeps the focus on the button at the first and last page
    this.prevBtn.addEventListener('click', function () { if (!isDisabled(self.prevBtn)) self.pageFlip.flipPrev(); });
    this.nextBtn.addEventListener('click', function () { if (!isDisabled(self.nextBtn)) self.pageFlip.flipNext(); });
    this.sidePrev.addEventListener('click', function () { self.pageFlip.flipPrev(); });
    this.sideNext.addEventListener('click', function () { self.pageFlip.flipNext(); });
    this.gotoInput.addEventListener('focus', function () { self.gotoInput.select(); });
    this.gotoInput.addEventListener('change', function () { self.goTo(parseInt(self.gotoInput.value, 10) || 1); });
    // Through listen(): the root can outlive this viewer and get a new one
    this.listen(root, 'keydown', function (e) {
      if (e.target.closest('input, textarea, select, [data-flipbook-text]')) return;
      if (e.key === 'ArrowRight') { self.pageFlip.flipNext(); e.preventDefault(); }
      if (e.key === 'ArrowLeft') { self.pageFlip.flipPrev(); e.preventDefault(); }
    });
    this.listen(window, 'hashchange', function () {
      var n = self.pageFromHash();
      if (n && self.visiblePages().indexOf(n) === -1) self.goTo(n);
    });

    this.textBtn.addEventListener('click', function () { self.toggleText(); });

    if (this.fsBtn) {
      this.fsBtn.addEventListener('click', function () {
        document.fullscreenElement ? document.exitFullscreen() : root.requestFullscreen();
      });
      this.listen(document, 'fullscreenchange', function () {
        self.fsBtn.setAttribute('aria-pressed', String(document.fullscreenElement === root));
        window.dispatchEvent(new Event('resize'));
      });
    }

    root.classList.remove('is-loading');
    root.classList.add('is-ready');
    this.update(false, true);
  };

  // Listeners outside the root, removed by destroy()
  Flipbook.prototype.listen = function (target, type, handler) {
    target.addEventListener(type, handler);
    this.cleanup.push(function () { target.removeEventListener(type, handler); });
  };

  Flipbook.prototype.destroy = function () {
    this.destroyed = true;
    this.cleanup.forEach(function (remove) { remove(); });
    this.cleanup = [];
    if (this.pageFlip) {
      // Ends the render loop; StPageFlip's own destroy() leaves it running (patched, see build-assets.sh)
      this.pageFlip.getRender().stopped = true;
      this.pageFlip.destroy();
    }
  };

  Flipbook.prototype.buildTextSection = function () {
    var L = this.labels;
    var heading = 'h' + (/^[2-6]$/.test(this.root.dataset.headingLevel || '') ? this.root.dataset.headingLevel : '2');
    var section = el('section', { 'class': 'mt-flipbook__text', 'data-flipbook-text': '', hidden: '' });
    this.data.pages.forEach(function (p) {
      var art = el('article', { 'data-page': String(p.number) });
      art.appendChild(el(heading)).textContent = L.page + ' ' + p.number;
      (p.text || L.noText).split('\n\n').forEach(function (t) { art.appendChild(el('p')).textContent = t; });
      section.appendChild(art);
    });
    return section;
  };

  Flipbook.prototype.pageFromHash = function () {
    var m = location.hash.match(new RegExp('^#' + escapeRegExp(this.hashKey) + '-(\\d+)$'));
    return m ? Math.min(this.count, Math.max(1, parseInt(m[1], 10))) : null;
  };

  Flipbook.prototype.preload = function (index, range) {
    range = range == null ? 4 : range;
    for (var i = Math.max(0, index - range); i <= Math.min(this.count - 1, index + range); i++) {
      var img = this.imgs[i];
      if (img.getAttribute('src')) continue;
      if (img.dataset.srcset) img.srcset = img.dataset.srcset;
      img.src = img.dataset.src;
    }
  };

  Flipbook.prototype.visiblePages = function () {
    var i = this.pageFlip.getCurrentPageIndex();
    if (this.pageFlip.getOrientation() === 'portrait' || i === 0) return [i + 1];
    var left = i % 2 === 1 ? i : i - 1;
    return [left + 1, left + 2].filter(function (n) { return n <= this.count; }, this);
  };

  Flipbook.prototype.goTo = function (n) {
    n = Math.min(this.count, Math.max(1, n));
    this.preload(n - 1);
    this.pageFlip.turnToPage(n - 1);
    this.update(true);
  };

  Flipbook.prototype.update = function (announce, initial) {
    var L = this.labels, v = this.visiblePages(), count = this.count;
    var label = v.length > 1 ? L.pages + ' ' + v[0] + ' ' + L.and + ' ' + v[1] : L.page + ' ' + v[0];
    var first = v[0] <= 1, last = v[v.length - 1] >= count;
    this.gotoInput.value = v[0];
    this.prevBtn.setAttribute('aria-disabled', String(first));
    this.nextBtn.setAttribute('aria-disabled', String(last));
    this.sidePrev.hidden = first;
    this.sideNext.hidden = last;
    this.progressBar.style.width = (v[v.length - 1] / count * 100) + '%';
    if (announce) this.status.textContent = label + ' ' + L.of + ' ' + count;
    // Keeps history.state: routers such as Turbo, Livewire or Swup store theirs in the entry
    if (!initial || this.pageFromHash()) history.replaceState(history.state, '', '#' + this.hashKey + '-' + v[0]);
    this.preload(this.pageFlip.getCurrentPageIndex());
    this.textSection.querySelectorAll('[data-page]').forEach(function (a) {
      a.classList.toggle('is-current', v.indexOf(parseInt(a.dataset.page, 10)) !== -1);
    });
  };

  Flipbook.prototype.toggleText = function () {
    var open = this.textSection.hidden;
    this.textSection.hidden = !open;
    this.textBtn.setAttribute('aria-pressed', String(open));
    if (!open) return;
    if (document.fullscreenElement) document.exitFullscreen();
    var target = this.textSection.querySelector('[data-page="' + this.visiblePages()[0] + '"]');
    if (!target) return;
    target.scrollIntoView({ behavior: this.reduceMotion ? 'auto' : 'smooth' });
    var h = target.querySelector('h2, h3, h4, h5, h6') || target;
    h.setAttribute('tabindex', '-1');
    h.focus({ preventScroll: true });
  };

  // Options of explicit init() calls, by flipbook id. A node that a framework copied or re-rendered
  // keeps or regains the id (ensureId), so it restarts with the same options; others do not get them.
  var optionsById = new Map();

  function isBound(node) {
    return instances.some(function (flipbook) { return flipbook.root === node && !flipbook.destroyed; });
  }

  // Removes what an earlier viewer built in node. Frameworks that render the page from its HTML
  // (Vue 2 mounting on an in-DOM template, for example) copy the node in that state, but without
  // the viewer behind it.
  function reset(node) {
    node.querySelectorAll(':scope > .mt-flipbook__stage, :scope > .mt-flipbook__controls, :scope > .mt-flipbook__progress, :scope > .mt-flipbook__sr, :scope > .mt-flipbook__error')
      .forEach(function (child) { child.remove(); });
    node.classList.remove('is-loading', 'is-ready', 'has-error');
    // The new viewer starts with the text version closed, so its toggle state matches
    var text = node.querySelector('[data-flipbook-text]');
    if (text) text.hidden = true;
  }

  // A viewer is live while its node is on the page and still holds what the viewer built. Morphing
  // (Livewire, Alpine morph) keeps the node but removes the built parts.
  function isLive(flipbook) {
    return flipbook.root.isConnected && (!flipbook.stage || flipbook.root.contains(flipbook.stage));
  }

  // Destroys the viewers that are no longer live, so init() can start their nodes again
  function prune() {
    instances = instances.filter(function (flipbook) {
      if (isLive(flipbook)) return true;
      flipbook.destroy();
      return false;
    });
  }

  // Destroys the viewer of node, if any
  function release(node) {
    instances = instances.filter(function (flipbook) {
      if (flipbook.root !== node) return true;
      flipbook.destroy();
      return false;
    });
  }

  function init(scope, options) {
    (scope || document).querySelectorAll(SELECTOR).forEach(function (node) {
      // Explicit options rebuild a running viewer: the observer may have started it first
      if (isBound(node)) {
        if (!options) return;
        release(node);
      }
      reset(node);
      // Marker for styles and integrations only; whether a node runs is decided by isBound()
      node.setAttribute('data-flipbook-ready', '');
      var flipbook = new Flipbook(node, options || optionsById.get(ensureId(node)));
      if (options) optionsById.set(flipbook.id, options);
      instances.push(flipbook);
      flipbook.load();
    });
  }

  // For single-page apps: destroys the flipbooks inside scope (all without a scope) and those no
  // longer on the page. Call it before content is replaced, then init() for the new content.
  function destroy(scope) {
    instances = instances.filter(function (flipbook) {
      if (flipbook.root.isConnected && scope && !scope.contains(flipbook.root)) return true;
      flipbook.destroy();
      optionsById.delete(flipbook.id);
      return false;
    });
  }

  // Starts flipbooks that appear after the first run: markup replaced by a framework after this
  // script ran (Vue, Alpine, Livewire morphing) or loaded later. Batched into one run per task.
  var scheduled = false;

  function schedule() {
    if (scheduled) return;
    scheduled = true;
    setTimeout(function () {
      scheduled = false;
      prune();
      init();
    }, 0);
  }

  function containsFlipbook(node) {
    return node.nodeType === 1 && (node.matches(SELECTOR) || node.querySelector(SELECTOR) !== null);
  }

  function hasStale() {
    return instances.some(function (flipbook) { return !isLive(flipbook); });
  }

  // Reacts to flipbooks that appear (start them), to viewers whose node left the page (destroy
  // them) and to nodes a morph emptied (start them again), also when nothing new is added.
  function watch() {
    if (!window.MutationObserver) return;
    new MutationObserver(function (records) {
      for (var i = 0; i < records.length; i++) {
        var added = records[i].addedNodes;
        for (var j = 0; j < added.length; j++) {
          if (containsFlipbook(added[j])) { schedule(); return; }
        }
        if (records[i].removedNodes.length && hasStale()) { schedule(); return; }
      }
    }).observe(document.documentElement, { childList: true, subtree: true });
  }

  window.MtFlipbook = { init: init, destroy: destroy, Flipbook: Flipbook };

  function start() {
    init();
    watch();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
