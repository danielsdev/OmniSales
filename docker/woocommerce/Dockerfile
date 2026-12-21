FROM wordpress:7.2-php8.4-apache

WORKDIR /usr/src/wordpress
ADD --checksum=sha256:6070f03b539574e8f74e1fecbe46f310f8319bdc5b75e67f2c080c1f0834b478 \
    https://downloads.wordpress.org/plugin/woocommerce.11.4.1.zip /tmp/woocommerce.zip
RUN php -r '$zip = new ZipArchive(); $zip->open("/tmp/woocommerce.zip"); $zip->extractTo("wp-content/plugins");' \
    && cp wp-config-docker.php wp-config.php

COPY install.php order.php /spike/
USER www-data
CMD ["sh", "-ec", "php /spike/install.php && php /spike/order.php"]
