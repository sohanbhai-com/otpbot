FROM php:8.2-apache

# Apache মডিউল + .htaccess চালু + আসল ভিজিটর IP (Render প্রক্সির পেছনে)
RUN a2enmod rewrite headers remoteip \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && printf 'RemoteIPHeader X-Forwarded-For\n' > /etc/apache2/conf-available/remoteip.conf \
 && a2enconf remoteip \
 && printf 'SetEnvIf X-Forwarded-Proto "https" HTTPS=on\nRedirectMatch 302 ^/admin/?$ /admin_index.php\nRedirectMatch 302 ^/admin/([A-Za-z0-9_]+)\\.php$ /admin_$1.php\n' > /etc/apache2/conf-available/flatadmin.conf \
 && a2enconf flatadmin \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY . /var/www/html/
COPY start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
 && chmod +x /usr/local/bin/start.sh \
 && mkdir -p /var/www/html/data /var/www/html/cache/avatars \
 && chown -R www-data:www-data /var/www/html

EXPOSE 10000
CMD ["/usr/local/bin/start.sh"]
