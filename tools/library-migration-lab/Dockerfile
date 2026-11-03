# Public dependency preparation only. No plugin/theme source enters this build.
FROM mcr.microsoft.com/playwright:v1.62.1-noble
USER root
ARG WP_VERSION
ARG WOO_VERSION
ARG LAB_UID=1001
ARG LAB_GID=1001
RUN printf '#!/bin/sh\nexit 101\n' > /usr/sbin/policy-rc.d \
 && apt-get update \
 && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    php8.3-cli php8.3-mysql php8.3-gd php8.3-mbstring php8.3-zip php8.3-curl php8.3-xml \
    mariadb-server mariadb-client curl ca-certificates unzip python3 \
 && rm -rf /var/lib/apt/lists/* \
 && (getent group "$LAB_GID" || groupadd --gid "$LAB_GID" lab) \
 && (getent passwd "$LAB_UID" || useradd --uid "$LAB_UID" --gid "$LAB_GID" --create-home lab)
RUN mkdir -p /opt/lab /opt/deps /opt/deps/wordpress \
 && curl --fail --location --proto '=https' --proto-redir '=https' --retry 3 \
    https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar -o /usr/local/bin/wp \
 && echo 'ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c  /usr/local/bin/wp' | sha256sum --check \
 && chmod +x /usr/local/bin/wp \
 && curl --fail --location --proto '=https' --proto-redir '=https' --retry 3 \
    "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" -o /opt/deps/wordpress.tar.gz \
 && curl --fail --location --proto '=https' --proto-redir '=https' --retry 3 \
    "https://downloads.wordpress.org/plugin/woocommerce.${WOO_VERSION}.zip" -o /opt/deps/woocommerce.zip \
 && tar -xzf /opt/deps/wordpress.tar.gz --strip-components=1 -C /opt/deps/wordpress \
 && unzip -q /opt/deps/woocommerce.zip -d /opt/deps \
 && sha256sum /opt/deps/wordpress.tar.gz /opt/deps/woocommerce.zip /usr/local/bin/wp > /opt/deps/downloads.sha256 \
 && wp core verify-checksums --allow-root --path=/opt/deps/wordpress --version="$WP_VERSION" --locale=en_US
RUN cd /opt/lab && npm install --ignore-scripts --no-audit --no-fund --save-exact playwright@1.62.1 \
 && dpkg-query -W php8.3-cli mariadb-server mariadb-client > /opt/deps/system-versions.txt
COPY . /opt/lab/
# No transport exists for PHP mail; the MU plugin also makes wp_mail a no-op.
RUN printf 'sendmail_path=/bin/false\ndisable_functions=mail\nSMTP=127.0.0.1\nsmtp_port=9\nzend.exception_ignore_args=1\n' > /etc/php/8.3/cli/conf.d/99-codela-lab.ini
ENV NODE_PATH=/opt/lab/node_modules HOME=/tmp CODELA_LAB_RUNTIME=1
USER ${LAB_UID}:${LAB_GID}
WORKDIR /work
ENTRYPOINT ["bash", "/opt/lab/run.sh"]
