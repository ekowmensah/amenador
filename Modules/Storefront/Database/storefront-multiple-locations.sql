-- Run once in phpMyAdmin against the POS database, then use Install / update
-- Storefront in the application to register the module migration and version.
CREATE TABLE IF NOT EXISTS `storefront_locations` (
  `storefront_setting_id` INT UNSIGNED NOT NULL,
  `location_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`storefront_setting_id`, `location_id`)
) ENGINE=InnoDB;
