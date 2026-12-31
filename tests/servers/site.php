<?php

// Makes a small site with saved pages, and the configuration of each server with the rules of one scenario.
[, $work, $scenario] = $argv;

$public = "{$work}/public";
$cache = "{$public}/cache/peak-cache/localhost";
$pages = [
    '' => 'home', '/about' => 'about', '/café/a b' => 'accents', '/fr' => 'french', '/news' => 'news',
    '/news/__q/category=2' => 'news 2', '/gone' => 'gone',
];

exec('rm -rf '.escapeshellarg($public));

foreach ($pages as $path => $text) {
    mkdir("{$cache}{$path}", 0755, true);
    $html = "SAVED {$text} é";
    file_put_contents("{$cache}{$path}/index.html", $html);
    file_put_contents("{$cache}{$path}/index.html.gz", gzencode($html));
}

file_put_contents("{$public}/index.php", '<?php echo "PHP ", $_SERVER["REQUEST_METHOD"], " ", $_SERVER["REQUEST_URI"];');
file_put_contents("{$public}/robots.txt", 'ROBOTS');

$rules = fn (string $server): string => file_get_contents("{$work}/rules/{$scenario}/{$server}");

file_put_contents("{$public}/.htaccess", $rules('apache').<<<'APACHE'


<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
APACHE);

file_put_contents("{$work}/apache.conf", <<<'APACHE'
<VirtualHost *:80>
    ServerName localhost
    DocumentRoot /site/public
    <Directory /site/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
APACHE);

file_put_contents("{$work}/nginx.conf", <<<NGINX
server {
    listen 80;
    server_name _;
    root /site/public;
    index index.php;

{$rules('nginx')}

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php$ {
        fastcgi_pass php:9000;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
    }
}
NGINX);

file_put_contents("{$work}/Caddyfile", <<<CADDY
:80 {
    root * /site/public
{$rules('caddy')}
    php_fastcgi php:9000
    file_server
}
CADDY);
