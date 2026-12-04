-- NULL identifies items that have not yet received tags.
SET @content_tag_sql := IF(
  EXISTS(SELECT 1 FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = 'media' AND column_name = 'tags'),
  'SELECT 1', 'ALTER TABLE `media` ADD COLUMN `tags` JSON DEFAULT NULL');
PREPARE content_tag_stmt FROM @content_tag_sql;
EXECUTE content_tag_stmt;
DEALLOCATE PREPARE content_tag_stmt;

SET @content_tag_sql := IF(
  EXISTS(SELECT 1 FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = 'blog_posts' AND column_name = 'tags'),
  'SELECT 1', 'ALTER TABLE `blog_posts` ADD COLUMN `tags` JSON DEFAULT NULL');
PREPARE content_tag_stmt FROM @content_tag_sql;
EXECUTE content_tag_stmt;
DEALLOCATE PREPARE content_tag_stmt;

SET @content_tag_sql := IF(
  EXISTS(SELECT 1 FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = 'portfolio_entries' AND column_name = 'tags'),
  'SELECT 1', 'ALTER TABLE `portfolio_entries` ADD COLUMN `tags` JSON DEFAULT NULL');
PREPARE content_tag_stmt FROM @content_tag_sql;
EXECUTE content_tag_stmt;
DEALLOCATE PREPARE content_tag_stmt;
