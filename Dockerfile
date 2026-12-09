FROM php:8.2-apache

# php:apache ইমেজে cURL আগে থেকেই আছে; শুধু CA সার্টিফিকেট নিশ্চিত করা হলো
RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates \
 && rm -rf /var/lib/apt/lists/*

# .htaccess কাজ করার জন্য mod_rewrite/headers + AllowOverride All
RUN a2enmod rewrite headers \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername

# PHP সেটিংস (ফাইল আপলোডের জন্য)
RUN { \
      echo "upload_max_filesize=64M"; \
      echo "post_max_size=64M"; \
      echo "memory_limit=256M"; \
      echo "max_execution_time=60"; \
      echo "display_errors=Off"; \
      echo "log_errors=On"; \
    } > /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/html
COPY . /var/www/html
RUN sed -i 's/\r$//' /var/www/html/docker-entrypoint.sh \
 && chmod +x /var/www/html/docker-entrypoint.sh \
 && chown -R www-data:www-data /var/www/html

EXPOSE 10000
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
