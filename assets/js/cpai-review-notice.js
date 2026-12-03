/**
 * Review prompt notice.
 *
 * - "Leave a review" button and stars: hide the notice in this tab
 *   (the new tab records the choice and opens WordPress.org).
 * - "X": WordPress hides the notice; also record it as a permanent dismiss.
 *
 * @since 1.2.4
 */
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        var notice = e.target.closest('.cpai-review-notice');
        if (!notice) {
            return;
        }

        if (e.target.closest('[data-cpai-review-hide]')) {
            notice.style.display = 'none';
            return;
        }

        if (e.target.closest('.notice-dismiss')) {
            var url = notice.getAttribute('data-dismiss-url');
            if (url) {
                fetch(url, { credentials: 'same-origin', keepalive: true, redirect: 'manual' });
            }
        }
    });
})();