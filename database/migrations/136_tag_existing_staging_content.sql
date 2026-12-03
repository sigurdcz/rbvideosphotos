-- Token-protected web maintenance dispatches the prepared seed SQL and reports
-- its verification results. Schema initialization only records this marker.
SET @staging_content_tag_migration = 1;
