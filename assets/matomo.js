/*
 * Suivi d'audience Matomo. Script « classique » (sans import/export) pour fonctionner aussi dans le back-office
 * EasyAdmin, qui ne charge pas l'importmap. Aucune valeur en dur : l'URL et l'identifiant de site viennent des
 * balises <meta name="matomo-url"> et <meta name="matomo-site-id"> (rendues seulement si le suivi est configuré).
 */
(function () {
    'use strict';

    var meta = function (name) {
        var element = document.querySelector('meta[name="' + name + '"]');
        return element ? element.getAttribute('content') : null;
    };

    var url = meta('matomo-url');
    var siteId = meta('matomo-site-id');
    if (!url || !siteId || window.__matomoInit) {
        return;
    }
    window.__matomoInit = true;

    var _paq = window._paq = window._paq || [];
    _paq.push(['trackPageView']);
    _paq.push(['enableLinkTracking']);
    _paq.push(['setTrackerUrl', url + 'matomo.php']);
    _paq.push(['setSiteId', siteId]);

    var script = document.createElement('script');
    script.async = true;
    script.src = url + 'matomo.js';
    document.head.appendChild(script);

    // Turbo Drive : les navigations suivantes ne rechargent pas la page. La première page est déjà comptée ci-dessus.
    var previousUrl = location.href;
    var firstLoad = true;
    document.addEventListener('turbo:load', function () {
        if (firstLoad) {
            firstLoad = false;
            return;
        }
        _paq.push(['setReferrerUrl', previousUrl]);
        _paq.push(['setCustomUrl', location.href]);
        _paq.push(['setDocumentTitle', document.title]);
        _paq.push(['trackPageView']);
        previousUrl = location.href;
    });
})();
