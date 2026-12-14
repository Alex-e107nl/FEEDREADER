<?php
/*
 * e107 website system - English Language File.
 * Plugin: feedreader (admin)
 */
if (!defined('e107_INIT')) { exit; }

define('FRLA_11', 'Path to image');
define('FRLA_12', 'Activation');
define('FRLA_13', 'Nowhere (inactive)');
define('FRLA_14', 'In menu only');
define('FRLA_18', 'Update interval in seconds');
define('FRLA_19', 'e.g. 3600: the feed updates every hour');
define('FRLA_20', 'In reader only');
define('FRLA_21', 'In both menu and reader');
define('FRLA_45', 'Number of items in menu');
define('FRLA_46', 'Number of items in reader');
define('FRLA_47', 'Theme colors');
define('FRLA_49', 'Feed Reader palette (default)');
define('FRLA_50', 'Follow the website (Bootstrap 5)');
define('FRLA_51', 'Use \'Follow the website\' to let the reader pick up the colors of your site\'s Bootstrap 5 theme, including its light/dark mode.');
define('FRLA_43', 'Feed Reader Help');
define('FRLA_48', 'Unable to save raw data in database.');
define('FRLA_42', '[h=4]Feed title[/h]
Enter a name to identify the feed.

[h=4]URL to RSS Feed[/h]
The RSS provider will give you a web address (URL) for the feed.

[h=4]Path to image[/h]
If the feed specifies an image, enter \'default\' to use it, or the path to your own image. Leave blank to use no image.

[h=4]Description[/h]
Enter a short description for the feed, or \'default\' to use the description defined in the feed (if there is one).

[h=4]Update interval[/h]
Enter the number of seconds before the feed is refreshed.

For example, 1800 = 30 Minutes, 3600 = 1 Hour, 86400 = 1 Day.

[h=4]Activation[/h]
Choose where the feed is shown: in the menu, in the three pane reader, or both. To see feeds in an e107 menu you will need to activate the [b]Feed Reader[/b] menu in the [link=".e_ADMIN."menus.php]Menu Manager[/link].

[h=4]Number of items[/h]
Limits how many items of the feed are shown in the menu and in the reader. 0 or blank shows all items.');
