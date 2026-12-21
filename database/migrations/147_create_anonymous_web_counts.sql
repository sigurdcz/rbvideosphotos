CREATE TABLE IF NOT EXISTS `anonymous_web_counts` (
  `site_id` INT UNSIGNED NOT NULL,
  `counted_on` DATE NOT NULL,
  `metric` ENUM('page_view', 'reject_all') NOT NULL,
  `page_path` VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `total` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`site_id`, `counted_on`, `metric`, `page_path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
