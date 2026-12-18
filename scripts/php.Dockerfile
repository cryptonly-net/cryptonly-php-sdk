# PHP for scripts/test.sh: an official image plus what PHPUnit needs and some images leave out.
ARG PHP_IMAGE=php:cli
FROM ${PHP_IMAGE}
RUN if ! php -m | grep -qi '^mbstring$'; then \
		apt-get update && apt-get install -y --no-install-recommends libonig-dev \
		&& docker-php-ext-install mbstring \
		&& rm -rf /var/lib/apt/lists/*; \
	fi
