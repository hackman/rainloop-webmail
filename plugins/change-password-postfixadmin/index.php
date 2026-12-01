<?php

class ChangePasswordPostfixadminPlugin extends \RainLoop\Plugins\AbstractPlugin
{
	public function Init()
	{
		$this->addHook('main.fabrica', 'MainFabrica');
	}

	/**
	 * @param string $sName
	 * @param mixed $oProvider
	 */
	public function MainFabrica($sName, &$oProvider)
	{
		switch ($sName)
		{
			case 'change-password':
				include_once __DIR__.'/ChangePasswordPostfixadminDriver.php';
				$oProvider = new ChangePasswordPostfixadminDriver();
				$oProvider
					->SetLogger($this->Manager()->Actions()->Logger())
					->SetAllowedEmails(\strtolower(\trim($this->Config()->Get('plugin', 'allowed_emails', ''))))
					->SetHost($this->Config()->Get('plugin', 'db_host', ''))
					->SetPort((int) $this->Config()->Get('plugin', 'db_port', 3306))
					->SetUser($this->Config()->Get('plugin', 'db_user', ''))
					->SetPass($this->Config()->Get('plugin', 'db_pass', ''))
					->SetDatabase($this->Config()->Get('plugin', 'db_name', ''))
					->SetEncrypt($this->Config()->Get('plugin', 'encrypt', ''))
					->SetDomainConfig(\trim($this->Config()->Get('plugin', 'domain_config', '')))
				;
				break;
		}
	}

	/**
	 * @return array
	 */
	public function configMapping()
	{
		$aDomainSchema = array(
			array('host', \RainLoop\Enumerations\PluginPropertyType::STRING, 'MySQL Host', ''),
			array('port', \RainLoop\Enumerations\PluginPropertyType::INT, 'MySQL Port', '3306'),
			array('user', \RainLoop\Enumerations\PluginPropertyType::STRING, 'MySQL User', ''),
			array('pass', \RainLoop\Enumerations\PluginPropertyType::PASSWORD, 'MySQL Password', ''),
			array('dbname', \RainLoop\Enumerations\PluginPropertyType::STRING, 'Database Name', ''),
			array('encrypt', \RainLoop\Enumerations\PluginPropertyType::SELECTION, 'Encryption',
				array('bcrypt', 'sha512-crypt', 'sha256-crypt', 'md5-crypt', 'plain-md5'))
		);

		$bHasDomainList = \defined('RainLoop\\Enumerations\\PluginPropertyType::DOMAIN_LIST');

		$oDomainConfig = \RainLoop\Plugins\Property::NewInstance('domain_config')
			->SetLabel('Per-domain DB Configuration')
			->SetDescription('Override DB connection settings for specific domains. Domains not listed here use the default settings above.');

		if ($bHasDomainList)
		{
			$oDomainConfig
				->SetType(\RainLoop\Enumerations\PluginPropertyType::DOMAIN_LIST)
				->SetDefaultValue($aDomainSchema);
		}
		else
		{
			$oDomainConfig
				->SetType(\RainLoop\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDefaultValue('');
		}

		return array(
			\RainLoop\Plugins\Property::NewInstance('allowed_emails')->SetLabel('Allowed emails')
				->SetType(\RainLoop\Enumerations\PluginPropertyType::STRING_TEXT)
				->SetDescription('Allowed emails, space as delimiter, wildcard supported. Example: user1@domain1.net user2@domain1.net *@domain2.net')
				->SetDefaultValue('*'),
			\RainLoop\Plugins\Property::NewInstance('db_host')->SetLabel('Default MySQL Host')
				->SetDefaultValue('127.0.0.1'),
			\RainLoop\Plugins\Property::NewInstance('db_port')->SetLabel('Default MySQL Port')
				->SetType(\RainLoop\Enumerations\PluginPropertyType::INT)
				->SetDefaultValue(3306),
			\RainLoop\Plugins\Property::NewInstance('db_user')->SetLabel('Default MySQL User')
				->SetDefaultValue('postfixadmin'),
			\RainLoop\Plugins\Property::NewInstance('db_pass')->SetLabel('Default MySQL Password')
				->SetType(\RainLoop\Enumerations\PluginPropertyType::PASSWORD),
			\RainLoop\Plugins\Property::NewInstance('db_name')->SetLabel('Default MySQL Database')
				->SetDefaultValue('postfixadmin'),
			\RainLoop\Plugins\Property::NewInstance('encrypt')->SetLabel('Default Password Encryption')
				->SetType(\RainLoop\Enumerations\PluginPropertyType::SELECTION)
				->SetDefaultValue(array('bcrypt', 'sha512-crypt', 'sha256-crypt', 'md5-crypt', 'plain-md5')),
			$oDomainConfig
		);
	}
}
