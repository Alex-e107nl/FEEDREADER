CREATE TABLE feedreader (
  feedreader_id int(10) unsigned NOT NULL auto_increment,
  feedreader_name varchar(150) NOT NULL default '',
  feedreader_url varchar(250) NOT NULL default '',
  feedreader_data longtext NOT NULL,
  feedreader_timestamp int(10) unsigned NOT NULL default '0',
  feedreader_description text NOT NULL,
  feedreader_image varchar(250) NOT NULL default '',
  feedreader_active tinyint(1) unsigned NOT NULL default '0',
  feedreader_updateint int(10) unsigned NOT NULL default '0',
  PRIMARY KEY  (feedreader_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
