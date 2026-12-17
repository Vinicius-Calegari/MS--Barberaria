FROM php:8.4-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev && docker-php-ext-install pdo_mysql mbstring && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && sed -ri 's/^Listen 80$/Listen 10000/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' /etc/apache2/sites-available/000-default.conf \
    && echo 'ServerName localhost' >> /etc/apache2/apache2.conf

# Photos from the admin are shrunk in the browser, but allow up to 4 MB just in case.
RUN printf 'upload_max_filesize=4M\npost_max_size=8M\n' > /usr/local/etc/php/conf.d/uploads.ini

RUN printf '%s\n' \
    '<DirectoryMatch "^/var/www/html/(config|database|\.git|\.github)(/|$)">' \
    '  Require all denied' \
    '</DirectoryMatch>' \
    '<FilesMatch "^(\.env.*|Dockerfile|Caddyfile|README\.md|railway\.json|\.gitignore)$">' \
    '  Require all denied' \
    '</FilesMatch>' \
    > /etc/apache2/conf-available/ms-barbearia-security.conf \
    && a2enconf ms-barbearia-security

COPY . /var/www/html/
WORKDIR /var/www/html

EXPOSE 10000
CMD ["apache2-foreground"]
