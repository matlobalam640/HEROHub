<script>
(function () {
  var BASE = 'https://paymentsheroclientrescue.com/pay/';
  var BY_JOIN = {
    o6f35cnoS7epwojG3: 'HR-02CY',
    S4G5ZxJKkeothgkTL: 'HR-02CM',
    uyrGpz5oNScNrBXC8: 'HR-02Y',
    HCCTw2PEJyBBsuha3: 'HR-02M',
    bo5TEcFB8KqH69TMR: 'HR-03-Y',
    qXgbtjzdk5uYgx7SD: 'HR-03-M',
    WMagApfTGZ25WoAQr: 'HR-03CY',
    iMukRh8DXJHxQW3CN: 'HR-03CM',
    // Family of 5
    c4FcH8P9oYJ7w4zk6: 'HR-04M',
    QSzJ9Wyd5yCEWktXA: 'HR-03CY-5',
    '4WrLwmkCfnNMLQPXu': 'HR-03CM-5'
  };
  var BY_AMOUNT = {
    '250|annual': 'HR-02Y',
    '27|month': 'HR-02M',
    '500|annual': 'HR-02CY',
    '53|month': 'HR-02CM',
    '400|annual': 'HR-03-Y',
    '43|month': 'HR-03-M',
    '795|annual': 'HR-03CY',
    '83|month': 'HR-03CM',
    // Family of 5 (amountKey Math.round: 947.50->948, 95.70->96, 108.50->109)
    '440|annual': 'HR-04Y',
    '47|month': 'HR-04M',
    '948|annual': 'HR-03CY-5',
    '96|month': 'HR-03CM-5',
    // Family of 6
    '480|annual': 'HR-03-6Y',
    '51|month': 'HR-03-6M',
    '1100|annual': 'HR-03CY-6',
    '109|month': 'HR-03CM-6'
  };
  // Bare short-term prices (no Annual/Monthly label on the card)
  var BY_BARE = {
    '40': 'HR-01A',
    '40.00': 'HR-01A',
    '75': 'HR-01AC',
    '75.00': 'HR-01AC',
    '65': 'HR-01B',
    '65.00': 'HR-01B',
    '110.5': 'HR-01C',
    '110.50': 'HR-01C'
  };

  function joinId(href) {
    var m = String(href || '').match(/joinit\.com\/o\/[^/]+\/([^/?#]+)/i);
    return m ? m[1] : null;
  }

  function amountKey(text) {
    var t = String(text || '').replace(/\s+/g, ' ').trim();
    var m = t.match(/(\d+(?:\.\d+)?)\s*(Annual|Yearly|Month)/i);
    if (!m) return null;
    var kind = /Annual|Yearly/i.test(m[2]) ? 'annual' : 'month';
    return Math.round(parseFloat(m[1], 10)) + '|' + kind;
  }

  function isPriceLike(text) {
    var t = String(text || '').replace(/\s+/g, ' ').trim();
    return /^\$?\s*\d+(?:\.\d+)?(?:\s*(?:Annual|Yearly|Month(?:ly)?))?$/i.test(t);
  }

  function isChooseLike(text) {
    return /^CHOOSE\b/i.test(String(text || '').replace(/\s+/g, ' ').trim());
  }

  function cardRoot(el) {
    try {
      return el && el.closest
        ? (el.closest('.wixui-box') ||
          el.closest('[data-testid="mesh-container-content"]') ||
          (el.parentElement && el.parentElement.parentElement) ||
          el.parentElement)
        : null;
    } catch (e) {
      return null;
    }
  }

  // Smallest ancestor that contains both a price amount and a CHOOSE button.
  function planColumn(el) {
    try {
      var n = el;
      for (var depth = 0; n && depth < 14; depth++) {
        var links = n.querySelectorAll ? n.querySelectorAll('a') : [];
        var hasPrice = false;
        var hasChoose = false;
        for (var i = 0; i < links.length; i++) {
          var t = String(links[i].textContent || '').replace(/\s+/g, ' ').trim();
          if (isChooseLike(t)) hasChoose = true;
          else if (isPriceLike(t)) hasPrice = true;
        }
        if (hasPrice && hasChoose) return n;
        n = n.parentElement;
      }
    } catch (e) {}
    return cardRoot(el);
  }

  function contextText(el) {
    try {
      var box = planColumn(el) || cardRoot(el);
      return ((box && box.innerText) || (el && el.parentElement && el.parentElement.innerText) || '').toLowerCase();
    } catch (e) {
      return '';
    }
  }

  // Prefer local card "per year/month" over the global tab — hidden sibling panels
  // would otherwise inherit the wrong billing period from the selected tab.
  function periodFromContext(el) {
    var ctx = contextText(el);
    var hasPerMonth = /\bper\s*month\b/.test(ctx);
    var hasPerYear = /\bper\s*year\b/.test(ctx);
    if (hasPerMonth && !hasPerYear) return 'month';
    if (hasPerYear && !hasPerMonth) return 'annual';

    try {
      var selected = document.querySelector('[role="tab"][aria-selected="true"]');
      if (selected) {
        var st = String(selected.textContent || '').toLowerCase();
        if (/month/.test(st)) return 'month';
        if (/year|annual/.test(st)) return 'annual';
      }
    } catch (e) {}

    if (/per\s*month|\/\s*mo|monthly/.test(ctx)) return 'month';
    if (/per\s*year|\/\s*year|annual|yearly/.test(ctx)) return 'annual';
    return null;
  }

  function bareCode(text, el) {
    var t = String(text || '').replace(/\s+/g, ' ').trim().replace(/^\$/, '');
    if (!/^\d+(?:\.\d+)?$/.test(t)) return null;
    if (BY_BARE[t]) return BY_BARE[t];
    var n = String(Math.round(parseFloat(t, 10) * 100) / 100);
    if (BY_BARE[n]) return BY_BARE[n];

    var period = periodFromContext(el);
    if (period) {
      var key = Math.round(parseFloat(t, 10)) + '|' + period;
      if (BY_AMOUNT[key]) return BY_AMOUNT[key];
    }

    var ctx = contextText(el);
    if (ctx.indexOf('10-day') !== -1 || ctx.indexOf('10 day') !== -1) {
      if (ctx.indexOf('vip') !== -1 && (t === '75' || t === '75.00')) return 'HR-01AC';
      if (t === '40' || t === '40.00') return 'HR-01A';
    }
    return null;
  }

  function priceCode(text, el) {
    var key = amountKey(text);
    if (key && BY_AMOUNT[key]) return BY_AMOUNT[key];
    return bareCode(text, el);
  }

  function currentPayCode(href) {
    var m = String(href || '').match(/payments(?:\.|)heroclientrescue\.com\/pay\/([^/?#]+)/i);
    return m ? m[1] : null;
  }

  function isGoodPortalHref(href) {
    return !!currentPayCode(href) && /paymentsheroclientrescue\.com\/pay\//i.test(String(href || ''));
  }

  // CHOOSE on the same plan column — source of truth for the price link.
  function chooseCodeFromColumn(el) {
    var box = planColumn(el);
    if (!box) return null;
    var links = box.querySelectorAll('a');
    for (var i = 0; i < links.length; i++) {
      var a = links[i];
      if (!isChooseLike(a.textContent)) continue;
      var href = a.getAttribute('href') || a.href || '';
      if (isGoodPortalHref(href)) return currentPayCode(href);
      var id = joinId(href);
      if (id && BY_JOIN[id]) return BY_JOIN[id];
    }
    return null;
  }

  // Amount on the same plan column (used when CHOOSE still has JoinIt / empty href).
  function priceCodeFromColumn(el) {
    var box = planColumn(el);
    if (!box) return null;
    var nodes = box.querySelectorAll('a, h1, h2, h3, h4, h5, h6, p, span');
    for (var i = 0; i < nodes.length; i++) {
      var node = nodes[i];
      if (node === el || (el.contains && el.contains(node))) continue;
      var t = String(node.textContent || '').replace(/\s+/g, ' ').trim();
      if (!isPriceLike(t)) continue;
      var code = priceCode(t, node);
      if (code) return code;
    }
    return null;
  }

  // Price links follow the CHOOSE button on the same card.
  // CHOOSE keeps a good portal href when already set; otherwise uses amount / JoinIt.
  function resolveCode(a) {
    var href = a.getAttribute('href') || a.href || '';
    var text = a.textContent;

    if (isPriceLike(text)) {
      var fromBtn = chooseCodeFromColumn(a);
      if (fromBtn) return fromBtn;
      var fromPrice = priceCode(text, a);
      if (fromPrice) return fromPrice;
      var idP = joinId(href);
      if (idP && BY_JOIN[idP]) return BY_JOIN[idP];
      return null;
    }

    if (isChooseLike(text)) {
      if (isGoodPortalHref(href)) return currentPayCode(href);
      var fromColPrice = priceCodeFromColumn(a);
      if (fromColPrice) return fromColPrice;
      var fromOwnPrice = priceCode(text, a);
      if (fromOwnPrice) return fromOwnPrice;
      var idC = joinId(href);
      if (idC && BY_JOIN[idC]) return BY_JOIN[idC];
      return null;
    }

    var fromAmt = priceCode(text, a);
    if (fromAmt) return fromAmt;
    var id = joinId(href);
    if (id && BY_JOIN[id]) return BY_JOIN[id];
    return null;
  }

  function portalUrl(code) { return BASE + code; }

  function isBrokenHref(href) {
    var h = String(href || '').trim();
    return !h || h === '#' || h === 'null' || /^javascript:/i.test(h) ||
      /payments\.heroclientrescue\.com/i.test(h);
  }

  function shouldTouch(a, code) {
    var href = a.getAttribute('href') || a.href || '';
    if (currentPayCode(href) === code && /paymentsheroclientrescue\.com\/pay\//i.test(href)) return false;
    var isJoin = /joinit\.com/i.test(href);
    var isPortal = /payments(?:\.|)heroclientrescue\.com\/pay\//i.test(href);
    if (isJoin || isBrokenHref(href)) return true;
    if (isPortal) return true;
    if (isPriceLike(a.textContent) || isChooseLike(a.textContent)) return true;
    if (amountKey(a.textContent) && BY_AMOUNT[amountKey(a.textContent)]) return true;
    return false;
  }

  function applyCode(a, code) {
    if (!code || !shouldTouch(a, code)) return;
    a.setAttribute('href', portalUrl(code));
    if (!a.getAttribute('target')) a.setAttribute('target', '_blank');
    a.setAttribute('rel', 'noopener noreferrer');
  }

  function rewritePriceLinks() {
    // Pass 1: fix CHOOSE buttons first (keep good portal hrefs / resolve from amount).
    Array.prototype.forEach.call(document.querySelectorAll('a'), function (a) {
      if (!isChooseLike(a.textContent)) return;
      applyCode(a, resolveCode(a));
    });
    // Pass 2: force every price link to match its CHOOSE button.
    Array.prototype.forEach.call(document.querySelectorAll('a'), function (a) {
      if (!isPriceLike(a.textContent)) return;
      applyCode(a, resolveCode(a));
    });
  }

  // Final sweep: any remaining price/CHOOSE pair in a column must share one portal code.
  function syncPricesToButtons() {
    Array.prototype.forEach.call(document.querySelectorAll('a'), function (choose) {
      if (!isChooseLike(choose.textContent)) return;
      var href = choose.getAttribute('href') || choose.href || '';
      var code = currentPayCode(href);
      if (!code || !isGoodPortalHref(href)) {
        code = resolveCode(choose);
        if (code) applyCode(choose, code);
        href = choose.getAttribute('href') || choose.href || '';
        code = currentPayCode(href);
      }
      if (!code) return;
      var box = planColumn(choose);
      if (!box) return;
      Array.prototype.forEach.call(box.querySelectorAll('a'), function (price) {
        if (price === choose) return;
        if (!isPriceLike(price.textContent)) return;
        applyCode(price, code);
      });
    });
  }

  function codeForElement(el) {
    var fromBtn = chooseCodeFromColumn(el);
    if (fromBtn) return fromBtn;
    return priceCode(el.textContent, el);
  }

  function linkBarePriceText() {
    var nodes = document.querySelectorAll('h1,h2,h3,h4,h5,h6,p,span');
    Array.prototype.forEach.call(nodes, function (el) {
      if (el.closest('a')) return;
      if (el.querySelector('a')) return;
      var t = String(el.textContent || '').replace(/\s+/g, ' ').trim();
      var isLabeled = /^\$?\s*\d+(?:\.\d+)?\s*(Annual|Yearly|Month(?:ly)?)$/i.test(t);
      var isBare = /^\$?\s*\d+(?:\.\d+)?$/.test(t);
      if (!isLabeled && !isBare) return;
      var code = codeForElement(el);
      if (!code) return;
      var a = document.createElement('a');
      a.href = portalUrl(code);
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
      a.style.color = 'inherit';
      a.style.textDecoration = 'inherit';
      a.style.cursor = 'pointer';
      while (el.firstChild) a.appendChild(el.firstChild);
      el.appendChild(a);
    });
  }

  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a') : null;
    if (!a) return;
    var code = resolveCode(a);
    if (!code) return;
    var href = a.getAttribute('href') || a.href || '';
    if (currentPayCode(href) === code && /paymentsheroclientrescue\.com\/pay\//i.test(href)) return;
    if (!shouldTouch(a, code)) return;
    e.preventDefault();
    e.stopPropagation();
    var url = portalUrl(code);
    a.setAttribute('href', url);
    if (a.target === '_blank') window.open(url, '_blank', 'noopener,noreferrer');
    else window.location.assign(url);
  }, true);

  function run() {
    rewritePriceLinks();
    linkBarePriceText();
    syncPricesToButtons();
  }

  run();
  setTimeout(run, 0);
  setTimeout(run, 200);
  setTimeout(run, 800);
  setTimeout(run, 2000);

  var runSoon = (function () {
    var t = null;
    return function () {
      if (t) clearTimeout(t);
      t = setTimeout(function () { t = null; run(); }, 50);
    };
  })();

  document.addEventListener('click', function (e) {
    var tab = e.target && e.target.closest ? e.target.closest('[role="tab"]') : null;
    if (tab) {
      setTimeout(run, 0);
      setTimeout(run, 200);
      setTimeout(run, 600);
      setTimeout(run, 1200);
    }
  }, true);

  if (window.MutationObserver) {
    var obs = new MutationObserver(function () { runSoon(); });
    var start = function () {
      if (document.body) {
        obs.observe(document.body, {
          childList: true,
          subtree: true,
          characterData: true,
          attributes: true,
          attributeFilter: ['href', 'aria-selected', 'class']
        });
      }
    };
    if (document.body) start();
    else document.addEventListener('DOMContentLoaded', start);
  }
})();
</script>
