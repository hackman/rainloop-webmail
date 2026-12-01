<?php

class ChangePasswordPostfixadminDriver implements \RainLoop\Providers\ChangePassword\ChangePasswordInterface
{
	/**
	 * @var string
	 */
	private $sAllowedEmails = '';

	/**
	 * @var string
	 */
	private $sHost = '127.0.0.1';

	/**
	 * @var int
	 */
	private $iPort = 3306;

	/**
	 * @var string
	 */
	private $sUser = '';

	/**
	 * @var string
	 */
	private $sPass = '';

	/**
	 * @var string
	 */
	private $sDatabase = '';

	/**
	 * @var string
	 */
	private $sEncrypt = 'bcrypt';

	/**
	 * @var string
	 */
	private $sDomainConfig = '';

	/**
	 * @var \MailSo\Log\Logger
	 */
	private $oLogger = null;

	/**
	 * @param \MailSo\Log\Logger $oLogger
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetLogger($oLogger)
	{
		if ($oLogger instanceof \MailSo\Log\Logger)
		{
			$this->oLogger = $oLogger;
		}

		return $this;
	}

	/**
	 * @param string $sAllowedEmails
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetAllowedEmails($sAllowedEmails)
	{
		$this->sAllowedEmails = $sAllowedEmails;
		return $this;
	}

	/**
	 * @param string $sHost
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetHost($sHost)
	{
		$this->sHost = $sHost;
		return $this;
	}

	/**
	 * @param int $iPort
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetPort($iPort)
	{
		$this->iPort = $iPort;
		return $this;
	}

	/**
	 * @param string $sUser
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetUser($sUser)
	{
		$this->sUser = $sUser;
		return $this;
	}

	/**
	 * @param string $sPass
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetPass($sPass)
	{
		$this->sPass = $sPass;
		return $this;
	}

	/**
	 * @param string $sDatabase
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetDatabase($sDatabase)
	{
		$this->sDatabase = $sDatabase;
		return $this;
	}

	/**
	 * @param string $sEncrypt
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetEncrypt($sEncrypt)
	{
		$this->sEncrypt = $sEncrypt;
		return $this;
	}

	/**
	 * @param string $sDomainConfig
	 * @return \ChangePasswordPostfixadminDriver
	 */
	public function SetDomainConfig($sDomainConfig)
	{
		$this->sDomainConfig = $sDomainConfig;
		return $this;
	}

	/**
	 * @param \RainLoop\Model\Account $oAccount
	 * @return bool
	 */
	public function PasswordChangePossibility($oAccount)
	{
		return $oAccount && $oAccount->Email() &&
			\RainLoop\Plugins\Helper::ValidateWildcardValues($oAccount->Email(), $this->sAllowedEmails);
	}

	/**
	 * @param \RainLoop\Account $oAccount
	 * @param string $sPrevPassword
	 * @param string $sNewPassword
	 * @return bool
	 */
	public function ChangePassword(\RainLoop\Account $oAccount, $sPrevPassword, $sNewPassword)
	{
		if ($this->oLogger)
		{
			$this->oLogger->Write('PostfixAdmin: Try to change password for '.$oAccount->Email());
		}

		$sEmail = $oAccount->Email();
		$sDomain = \MailSo\Base\Utils::GetDomainFromEmail($sEmail);

		$aDbConfig = $this->GetDomainDbConfig($sDomain);

		$bResult = false;

		try
		{
			$sDsn = 'mysql:host='.$aDbConfig['host'].';port='.$aDbConfig['port'].';dbname='.$aDbConfig['dbname'].';charset=utf8';
			$oPdo = new \PDO($sDsn, $aDbConfig['user'], $aDbConfig['pass'], array(
				\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION
			));

			// Verify current password
			$oStmt = $oPdo->prepare('SELECT password FROM mailbox WHERE username = :email AND active = 1');
			$oStmt->bindValue(':email', $sEmail, \PDO::PARAM_STR);
			$oStmt->execute();

			$aRow = $oStmt->fetch(\PDO::FETCH_ASSOC);
			if (!$aRow)
			{
				if ($this->oLogger)
				{
					$this->oLogger->Write('PostfixAdmin: Mailbox not found for '.$sEmail);
				}

				return false;
			}

			if (!$this->VerifyPassword($sPrevPassword, $aRow['password']))
			{
				if ($this->oLogger)
				{
					$this->oLogger->Write('PostfixAdmin: Current password verification failed for '.$sEmail);
				}

				return false;
			}

			// Hash the new password
			$sEncrypt = $aDbConfig['encrypt'];
			$sNewHash = $this->HashPassword($sNewPassword, $sEncrypt);
			if (!$sNewHash)
			{
				if ($this->oLogger)
				{
					$this->oLogger->Write('PostfixAdmin: Failed to hash new password with scheme: '.$sEncrypt);
				}

				return false;
			}

			// Update password and modified timestamp
			$oStmt = $oPdo->prepare('UPDATE mailbox SET password = :password, modified = NOW() WHERE username = :email');
			$oStmt->bindValue(':password', $sNewHash, \PDO::PARAM_STR);
			$oStmt->bindValue(':email', $sEmail, \PDO::PARAM_STR);

			if ($oStmt->execute() && $oStmt->rowCount() > 0)
			{
				$bResult = true;
				if ($this->oLogger)
				{
					$this->oLogger->Write('PostfixAdmin: Password changed successfully for '.$sEmail);
				}
			}
			else
			{
				if ($this->oLogger)
				{
					$this->oLogger->Write('PostfixAdmin: Update query affected 0 rows for '.$sEmail);
				}
			}
		}
		catch (\Exception $oException)
		{
			if ($this->oLogger)
			{
				$this->oLogger->WriteException($oException);
			}
		}

		return $bResult;
	}

	/**
	 * Returns the DB config for a given domain, merging any per-domain overrides
	 * on top of the default settings.
	 *
	 * @param string $sDomain
	 * @return array
	 */
	private function GetDomainDbConfig($sDomain)
	{
		$aDefaults = array(
			'host' => $this->sHost,
			'port' => $this->iPort,
			'user' => $this->sUser,
			'pass' => $this->sPass,
			'dbname' => $this->sDatabase,
			'encrypt' => $this->sEncrypt
		);

		if (empty($this->sDomainConfig))
		{
			return $aDefaults;
		}

		$aDomainConfig = @\json_decode($this->sDomainConfig, true);
		if (!\is_array($aDomainConfig))
		{
			if ($this->oLogger)
			{
				$this->oLogger->Write('PostfixAdmin: Invalid JSON in per-domain config, using defaults');
			}

			return $aDefaults;
		}

		$sDomainLower = \strtolower($sDomain);

		if (isset($aDomainConfig[$sDomainLower]) && \is_array($aDomainConfig[$sDomainLower]))
		{
			$aOverride = $aDomainConfig[$sDomainLower];

			return array(
				'host' => isset($aOverride['host']) ? (string) $aOverride['host'] : $aDefaults['host'],
				'port' => isset($aOverride['port']) ? (int) $aOverride['port'] : $aDefaults['port'],
				'user' => isset($aOverride['user']) ? (string) $aOverride['user'] : $aDefaults['user'],
				'pass' => isset($aOverride['pass']) ? (string) $aOverride['pass'] : $aDefaults['pass'],
				'dbname' => isset($aOverride['dbname']) ? (string) $aOverride['dbname'] : $aDefaults['dbname'],
				'encrypt' => isset($aOverride['encrypt']) ? (string) $aOverride['encrypt'] : $aDefaults['encrypt']
			);
		}

		return $aDefaults;
	}

	/**
	 * Verifies a plaintext password against a PostfixAdmin stored hash.
	 *
	 * @param string $sPassword
	 * @param string $sHash
	 * @return bool
	 */
	private function VerifyPassword($sPassword, $sHash)
	{
		// Extract scheme prefix if present: {SCHEME}hash
		if (\preg_match('/^\{([^}]+)\}(.+)$/', $sHash, $aMatches))
		{
			$sScheme = \strtoupper($aMatches[1]);
			$sStoredHash = $aMatches[2];

			switch ($sScheme)
			{
				case 'BLF-CRYPT':
				case 'CRYPT':
					return \password_verify($sPassword, $sStoredHash);

				case 'SHA512-CRYPT':
				case 'SHA256-CRYPT':
				case 'MD5-CRYPT':
					return \crypt($sPassword, $sStoredHash) === $sStoredHash;

				case 'PLAIN-MD5':
					return \md5($sPassword) === $sStoredHash;

				case 'SHA256':
					return \hash('sha256', $sPassword) === $sStoredHash;

				case 'SHA512':
					return \hash('sha512', $sPassword) === $sStoredHash;

				case 'CLEAR':
				case 'PLAIN':
					return $sPassword === $sStoredHash;
			}
		}

		// No scheme prefix — try as a crypt() hash or raw md5
		if (\strlen($sHash) === 32 && \ctype_xdigit($sHash))
		{
			return \md5($sPassword) === $sHash;
		}

		// Fallback: try crypt-based verification (covers bcrypt, sha512, etc. without prefix)
		return \crypt($sPassword, $sHash) === $sHash;
	}

	/**
	 * Hashes a password using the specified PostfixAdmin encryption scheme.
	 *
	 * @param string $sPassword
	 * @param string $sEncrypt
	 * @return string|false
	 */
	private function HashPassword($sPassword, $sEncrypt)
	{
		switch (\strtolower(\trim($sEncrypt)))
		{
			case 'bcrypt':
			case 'blf-crypt':
				$sHash = \password_hash($sPassword, PASSWORD_BCRYPT);
				return $sHash ? '{BLF-CRYPT}'.$sHash : false;

			case 'sha512-crypt':
				$sSalt = '$6$'.\bin2hex(\random_bytes(8)).'$';
				$sHash = \crypt($sPassword, $sSalt);
				return ($sHash && $sHash !== '*0' && $sHash !== '*1')
					? '{SHA512-CRYPT}'.$sHash : false;

			case 'sha256-crypt':
				$sSalt = '$5$'.\bin2hex(\random_bytes(8)).'$';
				$sHash = \crypt($sPassword, $sSalt);
				return ($sHash && $sHash !== '*0' && $sHash !== '*1')
					? '{SHA256-CRYPT}'.$sHash : false;

			case 'md5-crypt':
				$sSalt = '$1$'.\bin2hex(\random_bytes(4)).'$';
				$sHash = \crypt($sPassword, $sSalt);
				return ($sHash && $sHash !== '*0' && $sHash !== '*1')
					? '{MD5-CRYPT}'.$sHash : false;

			case 'plain-md5':
				return '{PLAIN-MD5}'.\md5($sPassword);
		}

		return false;
	}
}
