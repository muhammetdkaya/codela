# Third-Party Notices: KVKK PDF Runtime

The KVKK PDF runtime contains namespace-prefixed copies of the packages below.
Versions and source revisions are fixed by `composer.lock`. Namespace prefixing
performed by Strauss does not change the upstream license terms.

| Package | Version | License | Upstream |
| --- | --- | --- | --- |
| `dompdf/dompdf` | 3.1.6 | LGPL-2.1 | <https://github.com/dompdf/dompdf> |
| `dompdf/php-font-lib` | 1.0.2 | LGPL-2.1-or-later | <https://github.com/dompdf/php-font-lib> |
| `dompdf/php-svg-lib` | 1.0.2 | LGPL-3.0-or-later | <https://github.com/dompdf/php-svg-lib> |
| `masterminds/html5` | 2.10.1 | MIT | <https://github.com/Masterminds/html5-php> |
| `sabberworm/php-css-parser` | 9.4.0 | MIT | <https://github.com/MyIntervals/PHP-CSS-Parser> |
| `thecodingmachine/safe` | 2.5.0 | MIT | <https://github.com/thecodingmachine/safe> |

Composer-generated runtime files are distributed under Composer's MIT license.

The corresponding license texts are included in both the free and premium
packages at:

```text
vendor-prefixed/composer/LICENSE
vendor-prefixed/dompdf/dompdf/LICENSE.LGPL
vendor-prefixed/dompdf/php-font-lib/LICENSE
vendor-prefixed/dompdf/php-svg-lib/LICENSE
vendor-prefixed/masterminds/html5/LICENSE.txt
vendor-prefixed/sabberworm/php-css-parser/LICENSE
vendor-prefixed/thecodingmachine/safe/LICENSE
```

Do not remove or rename these files during minification or packaging. The
prefixed PHP sources remain included in both ZIPs, and `composer.lock` records
the exact upstream repositories and source revisions used to build them.

These dependencies are used only by the Agreements and Consent PDF runtime.
The free WordPress.org package includes `/modules/kvkk/`, so it also distributes
these third-party components and their license files.
