<?php

use App\Core\Env;

return [
    'sitemap_changefreq' => 'monthly',
    'sitemap_priority'   => '0.8',
    'default_robots'     => "User-agent: *\nAllow: /\n",
    'ai_training'       => Env::get('SEO_AI_TRAINING', 'allow'),
];
