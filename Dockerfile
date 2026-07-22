FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       apache2-utils \
       libcurl4-openssl-dev \
       libonig-dev \
    && docker-php-ext-install curl mbstring \
    && a2enmod headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html/

# Keep a seed copy outside the web root. When a Render persistent disk is
# mounted over /var/www/html/data, the startup script restores initial data
# only on the first run.
RUN mkdir -p /opt/parsanjeet-data-seed \
    && cp -a /var/www/html/data/. /opt/parsanjeet-data-seed/ \
    && chown -R www-data:www-data /var/www/html/data /opt/parsanjeet-data-seed

# Allow the app's .htaccess rules, block raw data and the emergency reset page.
RUN printf '%s\n' \
    '<Directory /var/www/html>' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    '<Directory /var/www/html/data>' \
    '    Require all denied' \
    '</Directory>' \
    '<Files "reset.php">' \
    '    Require all denied' \
    '</Files>' \
    > /etc/apache2/conf-available/parsanjeet-ems.conf \
    && a2enconf parsanjeet-ems

COPY render-start.sh /usr/local/bin/render-start.sh
RUN chmod +x /usr/local/bin/render-start.sh

EXPOSE 10000
CMD ["/usr/local/bin/render-start.sh"]
