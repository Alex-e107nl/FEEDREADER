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

CREATE TABLE IF NOT EXISTS feedreader_starred (
  starred_id int(10) unsigned NOT NULL auto_increment,
  feedreader_user int(10) unsigned NOT NULL default '0',
  item_id char(32) NOT NULL default '',
  feed_id int(10) unsigned NOT NULL default '0',
  title varchar(255) NOT NULL default '',
  link varchar(500) NOT NULL default '',
  summary text NOT NULL,
  body longtext NOT NULL,
  author varchar(150) NOT NULL default '',
  at int(10) unsigned NOT NULL default '0',
  starred_at int(10) unsigned NOT NULL default '0',
  PRIMARY KEY  (starred_id),
  UNIQUE KEY user_item (feedreader_user, item_id),
  KEY user_starred (feedreader_user, starred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
