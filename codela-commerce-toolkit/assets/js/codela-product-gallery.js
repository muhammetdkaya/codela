(function () {
    'use strict';

    var config = window.codelaProductGallery || {};
    var i18n = config.i18n || {};
    var controllers = new WeakMap();
    var trackSequence = 0;
    var scanScheduled = false;
    var mainProductRoot = null;
    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function getMode() {
        var mode = String(config.mode || '').toLowerCase();

        if (mode !== 'swipe' && mode !== 'editorial') {
            if (document.body && document.body.classList.contains('codela-product-gallery--editorial')) {
                return 'editorial';
            }
            if (document.body && document.body.classList.contains('codela-product-gallery--swipe')) {
                return 'swipe';
            }
            return 'theme';
        }

        return mode;
    }

    function directChild(parent, selector) {
        var children = parent ? parent.children : [];
        var index;

        for (index = 0; index < children.length; index += 1) {
            if (children[index].matches(selector)) {
                return children[index];
            }
        }

        return null;
    }

    function directChildren(parent, selector) {
        var matches = [];
        var children = parent ? parent.children : [];
        var index;

        for (index = 0; index < children.length; index += 1) {
            if (children[index].matches(selector)) {
                matches.push(children[index]);
            }
        }

        return matches;
    }

    function getTrack(root) {
        return root ? root.querySelector('.woocommerce-product-gallery__wrapper') : null;
    }

    function getSlides(root) {
        var track = getTrack(root);

        return directChildren(
            track,
            '.woocommerce-product-gallery__image, .woocommerce-product-gallery__image--placeholder'
        ).filter(function (slide) {
            return !slide.classList.contains('clone');
        });
    }

    function isSecondaryProductContext(product) {
        return !!(
            product &&
            product.closest &&
            product.closest(
                '[hidden], [aria-hidden="true"], [role="dialog"], .quick-view, .quickview, .product-quick-view, .elementor-popup-modal'
            )
        );
    }

    function isMainProductRoot(product) {
        var configuredId = parseInt(config.productId, 10) || 0;
        var configuredRoot = configuredId ? document.getElementById('product-' + String(configuredId)) : null;

        if (!product || isSecondaryProductContext(product)) {
            return false;
        }

        if (configuredRoot) {
            return product === configuredRoot;
        }

        if (mainProductRoot) {
            return product === mainProductRoot;
        }

        if (
            product.closest('main, #primary, .site-main, .content-area') ||
            document.querySelectorAll('div.product').length === 1
        ) {
            mainProductRoot = product;
            return true;
        }

        return false;
    }

    function owningProductRoot(root) {
        return root && root.closest ? root.closest('div.product') : null;
    }

    function getProductRoot(root) {
        var product = root ? root.parentElement : null;

        if (!product || !product.matches('div.product') || !isMainProductRoot(product)) {
            return null;
        }

        if (directChildren(product, '.woocommerce-product-gallery').length !== 1) {
            return null;
        }

        if (!directChild(product, '.summary')) {
            return null;
        }

        return product;
    }

    function isSupportedClassicGallery(root) {
        return !!(
            root &&
            root.nodeType === 1 &&
            root.matches('.woocommerce-product-gallery') &&
            getProductRoot(root) &&
            getTrack(root) &&
            getSlides(root).length
        );
    }

    function hasTransformedAncestor(root) {
        var node = root ? root.parentElement : null;
        var style;

        while (node && node !== document.documentElement) {
            style = window.getComputedStyle(node);
            if (
                (style.transform && style.transform !== 'none') ||
                (style.translate && style.translate !== 'none') ||
                (style.rotate && style.rotate !== 'none') ||
                (style.scale && style.scale !== 'none') ||
                (style.filter && style.filter !== 'none') ||
                (style.perspective && style.perspective !== 'none') ||
                /transform|perspective|filter/.test(String(style.willChange || ''))
            ) {
                return true;
            }
            node = node.parentElement;
        }

        return false;
    }

    function isFlexSlider(root) {
        if (!root) {
            return false;
        }

        if (root.classList.contains('flexslider') || !!root.querySelector('.flex-viewport')) {
            return true;
        }

        return !!(
            window.jQuery &&
            window.jQuery.fn &&
            window.jQuery.fn.flexslider &&
            window.jQuery(root).data('flexslider')
        );
    }

    function formatPosition(current, total) {
        var template = String(i18n.imagePosition || 'Image %1$d of %2$d');

        return template
            .replace(/%1\$d/g, String(current))
            .replace(/%2\$d/g, String(total));
    }

    function createArrowIcon(direction) {
        var namespace = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(namespace, 'svg');
        var path = document.createElementNS(namespace, 'polyline');

        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('width', '20');
        svg.setAttribute('height', '20');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        path.setAttribute('points', direction === 'previous' ? '15 18 9 12 15 6' : '9 18 15 12 9 6');
        svg.appendChild(path);

        return svg;
    }

    function createControls(track) {
        var controls = document.createElement('div');
        var previous = document.createElement('button');
        var next = document.createElement('button');
        var counter = document.createElement('span');
        var visualPosition = document.createElement('span');
        var spokenPosition = document.createElement('span');
        var generatedTrackId = false;

        if (!track.id) {
            trackSequence += 1;
            track.id = 'codela-product-gallery-track-' + String(trackSequence);
            generatedTrackId = true;
        }

        controls.className = 'codela-product-gallery__controls';
        controls.setAttribute('role', 'group');
        controls.setAttribute('aria-label', String(i18n.galleryLabel || 'Product gallery'));

        previous.type = 'button';
        previous.className = 'codela-product-gallery__button codela-product-gallery__button--previous';
        previous.setAttribute('aria-label', String(i18n.previousImage || 'Previous image'));
        previous.setAttribute('aria-controls', track.id);
        previous.appendChild(createArrowIcon('previous'));

        next.type = 'button';
        next.className = 'codela-product-gallery__button codela-product-gallery__button--next';
        next.setAttribute('aria-label', String(i18n.nextImage || 'Next image'));
        next.setAttribute('aria-controls', track.id);
        next.appendChild(createArrowIcon('next'));

        counter.className = 'codela-product-gallery__counter';
        visualPosition.className = 'codela-product-gallery__counter-visual';
        visualPosition.setAttribute('aria-hidden', 'true');
        spokenPosition.className = 'codela-product-gallery__counter-spoken';
        spokenPosition.setAttribute('role', 'status');
        spokenPosition.setAttribute('aria-live', 'polite');
        spokenPosition.setAttribute('aria-atomic', 'true');
        counter.appendChild(visualPosition);
        counter.appendChild(spokenPosition);

        controls.appendChild(previous);
        controls.appendChild(counter);
        controls.appendChild(next);

        return {
            element: controls,
            previous: previous,
            next: next,
            visualPosition: visualPosition,
            spokenPosition: spokenPosition,
            generatedTrackId: generatedTrackId
        };
    }

    function closestNativeIndex(track, slides) {
        var trackRect = track.getBoundingClientRect();
        var trackCenter = trackRect.left + (trackRect.width / 2);
        var closestIndex = 0;
        var closestDistance = Infinity;

        slides.forEach(function (slide, index) {
            var rect = slide.getBoundingClientRect();
            var distance = Math.abs((rect.left + (rect.width / 2)) - trackCenter);

            if (distance < closestDistance) {
                closestDistance = distance;
                closestIndex = index;
            }
        });

        return closestIndex;
    }

    function activeFlexIndex(root, slides, fallback) {
        var activeSlide = root.querySelector('.woocommerce-product-gallery__image.flex-active-slide');
        var activeThumbnail;
        var index;

        if (activeSlide) {
            index = slides.indexOf(activeSlide);
            if (index >= 0) {
                return index;
            }
        }

        activeThumbnail = root.querySelector('.flex-control-thumbs .flex-active');
        if (activeThumbnail && activeThumbnail.parentElement) {
            index = Array.prototype.indexOf.call(activeThumbnail.parentElement.parentElement.children, activeThumbnail.parentElement);
            if (index >= 0 && index < slides.length) {
                return index;
            }
        }

        return Math.max(0, Math.min(fallback, slides.length - 1));
    }

    function tameFlexSlider(root) {
        if (!window.jQuery) {
            return;
        }
        var instance = window.jQuery(root).data('flexslider');
        if (instance && instance.vars) {
            instance.vars.smoothHeight = false;
        }
    }

    function createSwipeController(root) {
        var track = getTrack(root);
        var slides = getSlides(root);
        var flexSlider = isFlexSlider(root);
        if (flexSlider) {
            tameFlexSlider(root);
        }
        var controls = createControls(track);
        var observer = null;
        var frame = 0;
        var announceTimer = 0;
        var currentIndex = 0;
        var onScroll;
        var onResize;
        var onMediaLoad;
        var onPrevious;
        var onNext;

        function updatePosition(announce) {
            slides = getSlides(root);
            if (!slides.length) {
                return;
            }

            currentIndex = flexSlider
                ? activeFlexIndex(root, slides, currentIndex)
                : closestNativeIndex(track, slides);
            currentIndex = Math.max(0, Math.min(currentIndex, slides.length - 1));

            if (slides[currentIndex]) {
                var activeHeight = Math.round(slides[currentIndex].getBoundingClientRect().height);
                if (activeHeight > 0) {
                    controls.element.style.height = String(activeHeight) + 'px';
                }
            }

            controls.visualPosition.textContent = String(currentIndex + 1) + ' / ' + String(slides.length);
            if (announce || !controls.spokenPosition.textContent) {
                controls.spokenPosition.textContent = formatPosition(currentIndex + 1, slides.length);
            }
            controls.previous.disabled = currentIndex === 0;
            controls.next.disabled = currentIndex === slides.length - 1;
        }

        function schedulePositionUpdate(announce) {
            if (frame) {
                window.cancelAnimationFrame(frame);
            }
            frame = window.requestAnimationFrame(function () {
                frame = 0;
                updatePosition(announce);
            });
        }

        function scheduleAnnouncement() {
            if (announceTimer) {
                window.clearTimeout(announceTimer);
            }
            announceTimer = window.setTimeout(function () {
                announceTimer = 0;
                updatePosition(true);
            }, reducedMotion ? 0 : 180);
        }

        function goTo(index) {
            var target = Math.max(0, Math.min(index, slides.length - 1));
            var thumbnails;
            var instance;

            if (target === currentIndex) {
                return;
            }

            if (flexSlider) {
                thumbnails = root.querySelectorAll('.flex-control-thumbs li img');
                if (thumbnails[target]) {
                    thumbnails[target].click();
                } else if (window.jQuery && window.jQuery.fn && window.jQuery.fn.flexslider) {
                    instance = window.jQuery(root).data('flexslider');
                    if (instance && typeof instance.flexAnimate === 'function') {
                        instance.flexAnimate(target, true);
                    }
                }
            } else if (slides[target] && typeof slides[target].scrollIntoView === 'function') {
                slides[target].scrollIntoView({
                    behavior: reducedMotion ? 'auto' : 'smooth',
                    block: 'nearest',
                    inline: 'start'
                });
            }

            currentIndex = target;
            window.setTimeout(function () {
                updatePosition(true);
            }, reducedMotion ? 0 : 180);
        }

        onScroll = function () {
            schedulePositionUpdate(false);
            scheduleAnnouncement();
        };
        onResize = function () {
            schedulePositionUpdate(false);
        };
        onMediaLoad = function () {
            schedulePositionUpdate(false);
        };
        onPrevious = function () {
            goTo(currentIndex - 1);
        };
        onNext = function () {
            goTo(currentIndex + 1);
        };

        root.appendChild(controls.element);
        root.classList.add('codela-gallery-has-controls');
        if (!flexSlider) {
            root.classList.add('codela-gallery-is-native-swipe');
            track.addEventListener('scroll', onScroll, { passive: true });
        }
        controls.previous.addEventListener('click', onPrevious);
        controls.next.addEventListener('click', onNext);
        root.addEventListener('load', onMediaLoad, true);
        window.addEventListener('resize', onResize, { passive: true });

        if (window.MutationObserver) {
            observer = new window.MutationObserver(function () {
                var nextSlides = getSlides(root);
                var nextFlexState = isFlexSlider(root);

                if (nextSlides.length !== slides.length || nextFlexState !== flexSlider) {
                    schedulePrepare(root);
                    return;
                }
                schedulePositionUpdate(false);
                scheduleAnnouncement();
            });
            observer.observe(root, {
                attributes: true,
                attributeFilter: ['class'],
                subtree: true
            });
        }

        updatePosition(false);

        return {
            mode: 'swipe',
            destroy: function () {
                if (frame) {
                    window.cancelAnimationFrame(frame);
                }
                if (announceTimer) {
                    window.clearTimeout(announceTimer);
                }
                if (observer) {
                    observer.disconnect();
                }
                track.removeEventListener('scroll', onScroll);
                controls.previous.removeEventListener('click', onPrevious);
                controls.next.removeEventListener('click', onNext);
                root.removeEventListener('load', onMediaLoad, true);
                window.removeEventListener('resize', onResize);
                if (controls.element.parentNode) {
                    controls.element.parentNode.removeChild(controls.element);
                }
                if (controls.generatedTrackId && track.id.indexOf('codela-product-gallery-track-') === 0) {
                    track.removeAttribute('id');
                }
            }
        };
    }

    function createEditorialController(root) {
        var observer = null;
        var frame = 0;

        function normalizeVisibleImages() {
            getSlides(root).forEach(function (slide) {
                var focusables;

                slide.removeAttribute('aria-hidden');
                if (slide.getAttribute('tabindex') === '-1') {
                    slide.removeAttribute('tabindex');
                }

                focusables = slide.querySelectorAll('[tabindex="-1"]');
                Array.prototype.forEach.call(focusables, function (element) {
                    element.removeAttribute('tabindex');
                });
            });
        }

        function scheduleNormalization() {
            if (frame) {
                return;
            }
            frame = window.requestAnimationFrame(function () {
                frame = 0;
                normalizeVisibleImages();
            });
        }

        if (window.MutationObserver) {
            observer = new window.MutationObserver(scheduleNormalization);
            observer.observe(root, {
                attributes: true,
                attributeFilter: ['aria-hidden', 'class', 'tabindex'],
                subtree: true
            });
        }

        normalizeVisibleImages();

        return {
            mode: 'editorial',
            destroy: function () {
                if (frame) {
                    window.cancelAnimationFrame(frame);
                }
                if (observer) {
                    observer.disconnect();
                }
            }
        };
    }

    function teardown(root) {
        var controller = controllers.get(root);

        if (root._codelaGalleryVisibilityTimer) {
            window.clearTimeout(root._codelaGalleryVisibilityTimer);
            root._codelaGalleryVisibilityTimer = 0;
        }
        if (controller && typeof controller.destroy === 'function') {
            controller.destroy();
        }
        controllers.delete(root);
        root.classList.remove(
            'codela-gallery-is-ready--swipe',
            'codela-gallery-is-ready--editorial',
            'codela-gallery-is-native-swipe',
            'codela-gallery-has-controls',
            'codela-gallery-is-single-image',
            'codela-gallery-can-fullbleed'
        );
        root.removeAttribute('data-codela-gallery-mode');
    }

    function makeVisibleWhenWooIsUnavailable(root) {
        if (root._codelaGalleryVisibilityTimer) {
            window.clearTimeout(root._codelaGalleryVisibilityTimer);
        }

        window.requestAnimationFrame(function () {
            if (
                root.isConnected &&
                root.style.opacity === '0' &&
                !isFlexSlider(root)
            ) {
                root.style.opacity = '1';
            }
        });

        /* Woo starts classic galleries at opacity:0. If its lifecycle is
         * interrupted by a theme or optimizer, never leave the main gallery
         * permanently invisible. The guard is deliberately limited to the
         * queried product and runs after Woo has had time to initialize. */
        root._codelaGalleryVisibilityTimer = window.setTimeout(function () {
            var computed;

            root._codelaGalleryVisibilityTimer = 0;
            if (!root.isConnected || !isMainProductRoot(owningProductRoot(root))) {
                return;
            }

            computed = window.getComputedStyle(root);
            if (computed.opacity === '0' || computed.visibility === 'hidden') {
                root.style.opacity = '1';
                root.style.visibility = 'visible';
                root.classList.add('codela-gallery-visibility-fallback');
            }
        }, 900);
    }

    function markClassicLayoutReady(root) {
        var product = getProductRoot(root);
        var firstActivation;

        if (!product) {
            return null;
        }

        firstActivation = !product.classList.contains('codela-product-layout-ready');
        mainProductRoot = product;
        product.classList.add('codela-product-layout-ready');
        document.body.classList.remove('codela-product-layout-fallback');
        document.body.classList.remove('codela-product-layout--block');
        document.body.classList.remove('codela-product-dom--block');
        document.body.classList.add('codela-product-layout--classic');
        document.body.classList.add('codela-product-dom--classic');
        document.body.setAttribute('data-codela-product-capability', 'classic-standard');

        if (firstActivation && typeof window.CustomEvent === 'function') {
            document.dispatchEvent(new window.CustomEvent('codela:product-layout-ready', {
                detail: { root: product, capability: 'classic-standard' }
            }));
        }

        return product;
    }

    function prepare(root) {
        var mode = getMode();
        var slides;

        if (mode === 'theme' || !isSupportedClassicGallery(root) || !markClassicLayoutReady(root)) {
            return;
        }

        if (controllers.has(root)) {
            teardown(root);
        }

        slides = getSlides(root);
        root.classList.add('codela-gallery-is-ready--' + mode);
        root.setAttribute('data-codela-gallery-mode', mode);

        // Full-bleed capability: the mobile 100vw trick assumes an ancestor
        // chain without transform-style containing blocks.
        if (mode === 'swipe' && !hasTransformedAncestor(root)) {
            root.classList.add('codela-gallery-can-fullbleed');
        }

        if (slides.length < 2) {
            root.classList.add('codela-gallery-is-single-image');
            controllers.set(root, { mode: mode, destroy: function () {} });
            makeVisibleWhenWooIsUnavailable(root);
            return;
        }

        if (mode === 'swipe') {
            controllers.set(root, createSwipeController(root));
        } else {
            controllers.set(root, createEditorialController(root));
        }

        makeVisibleWhenWooIsUnavailable(root);
    }

    function schedulePrepare(root) {
        if (!root || root._codelaGalleryPrepareScheduled) {
            return;
        }

        root._codelaGalleryPrepareScheduled = true;
        window.requestAnimationFrame(function () {
            root._codelaGalleryPrepareScheduled = false;
            if (root.isConnected) {
                prepare(root);
            }
        });
    }

    function scan(node) {
        var roots = [];
        var ancestorRoot;

        if (!node || node.nodeType !== 1) {
            return;
        }

        if (
            node.closest &&
            !node.closest('.codela-product-gallery__controls')
        ) {
            ancestorRoot = node.closest('.woocommerce-product-gallery');
            if (ancestorRoot) {
                roots.push(ancestorRoot);
            }
        }
        if (node.matches && node.matches('.woocommerce-product-gallery')) {
            roots.push(node);
        }
        if (node.querySelectorAll) {
            roots = roots.concat(Array.prototype.slice.call(node.querySelectorAll('.woocommerce-product-gallery')));
        }

        roots.filter(function (root, index) {
            return roots.indexOf(root) === index;
        }).forEach(function (root) {
            if (isSupportedClassicGallery(root)) {
                schedulePrepare(root);
            } else if (isMainProductRoot(owningProductRoot(root))) {
                /* Unsupported wrappers keep the theme layout, but still guard
                 * against Woo's pre-init opacity leaving the product blank. */
                makeVisibleWhenWooIsUnavailable(root);
            }
        });
    }

    function scheduleDocumentScan() {
        if (scanScheduled) {
            return;
        }

        scanScheduled = true;
        window.requestAnimationFrame(function () {
            scanScheduled = false;
            scan(document.body);
        });
    }

    function detectBlockSurface() {
        var blockGallery = document.querySelector(
            'main .wp-block-woocommerce-product-gallery, main .wp-block-woocommerce-product-image-gallery'
        );

        if (!blockGallery) {
            return false;
        }

        document.body.classList.add('codela-product-dom--block');
        document.body.classList.add('codela-product-layout-fallback');
        document.body.setAttribute('data-codela-product-capability', 'block-theme-fallback');

        return true;
    }

    function bindWooGalleryLifecycle() {
        if (!window.jQuery) {
            return;
        }

        window.jQuery(document)
            .off('.codelaProductGallery')
            .on(
                'wc-product-gallery-before-destroy.codelaProductGallery',
                '.woocommerce-product-gallery',
                function () {
                    if (controllers.has(this)) {
                        teardown(this);
                    }
                }
            )
            .on(
                'wc-product-gallery-after-init.codelaProductGallery',
                '.woocommerce-product-gallery',
                function () {
                    schedulePrepare(this);
                }
            );
    }

    function start() {
        var pageObserver;

        if (!document.body || !document.body.classList.contains('codela-product-layout') || getMode() === 'theme') {
            return;
        }

        scheduleDocumentScan();
        detectBlockSurface();

        window.setTimeout(function () {
            if (!document.querySelector('div.product.codela-product-layout-ready')) {
                document.body.classList.add('codela-product-layout-fallback');
                if (!document.body.classList.contains('codela-product-dom--block')) {
                    document.body.setAttribute('data-codela-product-capability', 'theme-fallback');
                }
            }
        }, 1000);

        if (window.MutationObserver) {
            pageObserver = new window.MutationObserver(function (records) {
                records.forEach(function (record) {
                    var hasRelevantRemoval = Array.prototype.some.call(record.removedNodes, function (node) {
                        return node.nodeType === 1 && !node.matches('.codela-product-gallery__controls');
                    });

                    Array.prototype.forEach.call(record.addedNodes, scan);
                    if (hasRelevantRemoval && record.target && record.target.nodeType === 1) {
                        scan(record.target);
                    }
                });
            });
            pageObserver.observe(document.body, { childList: true, subtree: true });
        }
    }

    bindWooGalleryLifecycle();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}());
