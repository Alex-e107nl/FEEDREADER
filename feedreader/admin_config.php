<?php
	/**
	 * e107 website system
	 *
	 * Copyright (C) 2008-2016 e107 Inc (e107.org)
	 * Released under the terms and conditions of the
	 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
	 *
	 * Plugin - feedreader
	 *
	 */

// Generated e107 Plugin Admin Area

require_once(__DIR__.'/../../class2.php');
if (!getperms('P') || !e107::isInstalled('feedreader'))
{
	e107::redirect('admin');
	exit;
}

e107::lan('feedreader',true, true);

// e107::lan() resolves the admin lan file to languages/<Lang>/<Lang>_admin.php
// in e107 2.x, but this plugin ships the flat layout (languages/<Lang>_admin.php).
// Make sure the admin language constants are defined either way, with an
// English fallback for site languages this plugin does not ship.
if (!defined('FRLA_11'))
{
    e107::includeLan(e_PLUGIN.'feedreader/languages/'.e_LANGUAGE.'_admin.php');
}
if (!defined('FRLA_11'))
{
    e107::includeLan(e_PLUGIN.'feedreader/languages/English_admin.php');
}

require_once(e_PLUGIN.'feedreader/feedreader_functions.php');


class feedreader_adminArea extends e_admin_dispatcher
{

	protected $modes = array(

		'main'	=> array(
			'controller' 	=> 'feedreader_ui',
			'path' 			=> null,
			'ui' 			=> 'feedreader_form_ui',
			'uipath' 		=> null
		),


	);


	protected $adminMenu = array(

		'main/list'			=> array('caption'=> LAN_MANAGE, 'perm' => 'P'),
		'main/create'		=> array('caption'=> LAN_CREATE, 'perm' => 'P'),
		'main/prefs'		=> array('caption'=> LAN_PREFS, 'perm' => 'P'),

	);

	protected $adminMenuAliases = array(
		'main/edit'	=> 'main/list'
	);

	protected $menuTitle = LAN_PLUGIN_FEEDREADER_NAME;
}



class feedreader_ui extends e_admin_ui
{

		protected $pluginTitle		= LAN_PLUGIN_FEEDREADER_NAME;
		protected $pluginName		= 'feedreader';
	//	protected $eventName		= 'feedreader-feedreader'; // remove comment to enable event triggers in admin.
		protected $table			= 'feedreader';
		protected $pid				= 'feedreader_id';
		protected $perPage			= 10;
		protected $batchDelete		= true;
		protected $batchCopy		= true;

		protected $listOrder		= 'feedreader_id DESC';

		protected $fields 		= array (  'checkboxes' =>   array ( 'title' => '', 'type' => null, 'data' => null, 'width' => '5%', 'thclass' => 'center', 'forced' => '1', 'class' => 'center', 'toggle' => 'e-multiselect',  ),
		  'feedreader_id' =>			array ( 'title' => LAN_ID, 'data' => 'int', 'width' => '5%', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		  'feedreader_name' =>		array ( 'title' => LAN_TITLE, 'type' => 'text', 'data' => 'str', 'required'=>true,  'width' => 'auto', 'inline' => true, 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		  'feedreader_url' =>			array ( 'title' => LAN_URL, 'type' => 'url', 'data' => 'str', 'required'=>true, 'inline'=>true, 'width' => 'auto',  'help' => '', 'readParms' => '', 'writeParms' => array('size'=>'xxlarge'), 'class' => 'left', 'thclass' => 'left',  ),
		  'feedreader_data' =>		array ( 'title' => LAN_DATA, 'type' => null,  'data' => false, 'width' => 'auto', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		  'feedreader_description' =>	array ( 'title' => LAN_DESCRIPTION, 'type' => 'textarea', 'data' => 'str', 'width' => '40%', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),
		  'feedreader_image' =>		array ( 'title' => FRLA_11, 'type' => 'method', 'data' => 'str', 'width' => 'auto', 'help' => LAN_OPTIONAL, 'readParms' => 'thumb=80x80', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),

		  'feedreader_updateint' =>	array ( 'title' => FRLA_18, 'type' => 'text', 'data' => 'int', 'inline'=>true, 'width' => 'auto', 'help' => FRLA_19, 'readParms' => '', 'writeParms' => array('default'=>3600), 'class' => 'left', 'thclass' => 'left',  ),
		  'feedreader_timestamp' =>	array ( 'title' => LAN_LAST_UPDATED, 'type' => 'method', 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => '', 'writeParms' => '', 'class' => 'left', 'thclass' => 'left',  ),

		  'feedreader_active' =>		array ( 'title' => FRLA_12, 'type' => 'radio', 'data' => 'int', 'width' => 'auto', 'help' => '', 'readParms' => '', 'writeParms' => array('default'=>3, 'optArray'=>array(FRLA_13,FRLA_14,FRLA_20,FRLA_21)), 'class' => 'left', 'thclass' => 'left',  ),

		  'feedreader_showmenu'	=>	array ( 'title' => FRLA_45, 'type'=>'method', 'data'=>false, 'class'=>'center', 'thclass'=>'center' ),
		  'feedreader_showmain'	=>	array ( 'title' => FRLA_46, 'type'=>'method', 'data'=>false, 'class'=>'center', 'thclass'=>'center'),

		  'options' 			=>	array ( 'title' => LAN_OPTIONS, 'type' => null, 'data' => null, 'width' => '8%', 'thclass' => 'center last', 'class' => 'center last', 'forced' => '1',  ),
		);

		protected $fieldpref = array('feedreader_name', 'feedreader_url', 'feedreader_updateint', 'feedreader_timestamp', 'feedreader_active', 'feedreader_showmenu', 'feedreader_showmain');


		protected $prefs = array(
			'feedreader_theme' => array('title' => FRLA_47, 'type' => 'dropdown', 'data' => 'str', 'help' => FRLA_51, 'writeParms' => array('default' => 'default', 'optArray' => array('default' => FRLA_49, 'bootstrap' => FRLA_50))),
		);


		public function init()
		{
			if($this->getAction() == 'edit' || $this->getAction() == 'create')
			{
				$this->fields['feedreader_updateint']['type'] = 'number';
			}
		}


		// ------- Customize Create --------

		public function beforeCreate($new_data, $old_data)
		{
			if(isset($new_data['feedreader_showmenu']))
			{
			    $new_data['feedreader_image'] = e107::getParser()->toDB($new_data['feedreader_image'])."::".intval($new_data['feedreader_showmenu'])."::".intval($new_data['feedreader_showmain']);
			}

			$new_data['feedreader_timestamp'] = 0;

			return $new_data;
		}

		public function afterCreate($new_data, $old_data, $id)
		{
			// beforeCreate() sets feedreader_timestamp = 0, so the new feed
			// is fetched from its source on first use. Nothing else to do.
		}

		public function onCreateError($new_data, $old_data)
		{
			// do something
		}


		// ------- Customize Update --------

		public function beforeUpdate($new_data, $old_data, $id)
		{
			if(isset($new_data['feedreader_showmenu']))
			{
			    $new_data['feedreader_image'] = e107::getParser()->toDB($new_data['feedreader_image'])."::".intval($new_data['feedreader_showmenu'])."::".intval($new_data['feedreader_showmain']);
			}

			$new_data['feedreader_timestamp'] = 0;


			return $new_data;
		}

		public function afterUpdate($new_data, $old_data, $id)
		{
			// A changed URL means the stored copy belongs to the old feed:
			// drop it so the new source is fetched cleanly. beforeUpdate()
			// already set feedreader_timestamp = 0 for every save.
			if($new_data['feedreader_url'] !== $old_data['feedreader_url'])
			{
				// 'WHERE' goes INSIDE the data array - update()'s 3rd
				// parameter is $debug, not a where clause.
				e107::getDb()->update('feedreader', array('feedreader_data' => '', 'WHERE' => 'feedreader_id = '.(int) $id));
			}
		}

		public function afterDelete($deleted_data, $id, $deleted_check)
		{
			return true;
		}

		public function afterCopy($result, $selected)
		{
			// Copied feeds start out unfetched so they pull their own data
			// on first use (the copy might otherwise keep the source's copy).
			if (is_array($selected))
			{
				foreach ($selected as $copyId)
				{
					// 'WHERE' inside the data array (3rd param is $debug!)
					e107::getDb()->update('feedreader', array('feedreader_timestamp' => 0, 'WHERE' => 'feedreader_id = '.(int) $copyId));
				}
			}
		}

		public function onUpdateError($new_data, $old_data, $id)
		{
			// do something
		}

}



class feedreader_form_ui extends e_admin_form_ui
{


	// Custom Method/Function
	function feedreader_active($curVal,$mode)
	{
		$frm = e107::getForm();

		switch($mode)
		{
			case 'read': // List Page
				return $curVal;
			break;

			case 'write': // Edit Page
				return $frm->text('feedreader_active',$curVal, 255, 'size=large');
			break;

			case 'filter':
			case 'batch':
				return  array();
			break;
		}
	}


	function feedreader_image($curVal,$mode)
	{
		$frm = e107::getForm();

		switch($mode)
		{
			case 'read': // List Page
				return $curVal;
			break;

			case 'write': // Edit Page

				$tmp = explode('::',$curVal);

				return $frm->text('feedreader_image',$tmp[0], 255, 'size=large');
			break;

			case 'filter':
			case 'batch':
				return  array();
			break;
		}
	}


	function feedreader_timestamp($curVal,$mode)
	{
		$frm = e107::getForm();

		switch($mode)
		{
			case 'read': // List Page
				if($curVal == 0)
				{
					return '-';
				}

				return e107::getParser()->toDate($curVal, 'relative');
			break;

			case 'write': // Edit Page

				return  e107::getParser()->toDate($curVal, 'relative').$this->hidden('feedreader_timestamp',0);
			break;

			case 'filter':
			case 'batch':
				return  array();
			break;
		}
	}

	function feedreader_showmain($curVal,$mode)
	{
		$frm = e107::getForm();

		switch($mode)
		{
			case 'read': // List Page
				$data = $this->getController()->getListModel()->get('feedreader_image');
				list($image,$menu,$main) = explode('::',$data);

				return intval($main);
			break;

			case 'write': // Edit Page

				$data = $this->getController()->getModel()->get('feedreader_image');
				list($image,$menu,$main) = explode('::',$data);

				if(empty($main))
				{
					$main = 10;
				}

				return $frm->number('feedreader_showmain',$main, 3);
			break;

			case 'filter':
			case 'batch':
				return  array();
			break;
		}
	}



	function feedreader_showmenu($curVal,$mode)
	{
		$frm = e107::getForm();

		switch($mode)
		{
			case 'read': // List Page
				$data = $this->getController()->getListModel()->get('feedreader_image');
				list($image,$menu,$main) = explode('::',$data);

				return intval($menu);
			break;

			case 'write': // Edit Page
				$data = $this->getController()->getModel()->get('feedreader_image');
				list($image,$menu,$main) = explode('::',$data);

				if(empty($menu))
				{
					$menu = 10;
				}

				return $frm->number('feedreader_showmenu',$menu, 3);
			break;

			case 'filter':
			case 'batch':
				return  array();
			break;
		}
	}
}


new feedreader_adminArea();

require_once(e_ADMIN."auth.php");
e107::getAdminUI()->runPage();

require_once(e_ADMIN."footer.php");
