<?php

/*
   Connect to a database using PDO (PHP Data Objects)
   Compatibility: PHP 8.4+
*/

namespace weatherUSA\PHPUtil;

use \PDO;
use \PDOException;
use \Pdo\Mysql;
use \Exception;

/**
 * Extended PDO wrapper with named-connection factory and convenience methods.
 *
 * @method MyPDOStatement prepare(string $query, array $options = [])
 * @method MyPDOStatement query(string $query, int|null $fetchMode = null, mixed ...$fetchModeArgs)
 */
class MyPDO extends PDO
{
	function tableStatus($table)
	{
		$query = 'SHOW TABLE STATUS LIKE "' . $table . '"';
		$stmt = parent::prepare($query);
		$result = $stmt->execute();
		$rtval = $stmt->fetch(PDO::FETCH_ASSOC);
		$stmt->closeCursor();
		return $rtval;
	}

	function arrayToSqlIn($array)
	{
		$str_in = '';
		$ran = FALSE;
		foreach($array as $str)
		{
			$str_in .= ($ran ? ', ' : '') . $this->quote($str);
			$ran = TRUE;
		}
		if(strlen($str_in) === 0)
		{
			return 'NULL';
		}
		else
		{
			return $str_in;
		}
	}

	/**
	 * @deprecated Snake case syntax should no longer be used.
	*/
	function array_to_mysql_in($array)
	{
		return $this->arrayToSqlIn($array);
	}

	function getField($query, $params = NULL)
	{
		if($params !== NULL)
		{
			// handle prepared statement
			$stmt = parent::prepare($query);
			$stmt->execute($params);
		}
		else
		{
			$stmt = parent::query($query);
		}
		$row = $stmt->fetch();
		if(is_array($row))
		{
			$retval = current($row);
		}
		else
		{
			$retval = $row;
		}
		$stmt->closeCursor();
		return $retval;
	}

	/**
	 * @deprecated Snake case syntax should no longer be used.
	*/
	function get_field($query)
	{
		return $this->getField($query);
	}

	public function setField($table, $id, $column, $value)
	{
		$stmt = $this->prepare('UPDATE ' . $table . ' SET ' . $this->keysToPlaceholders([$column], 'UPDATE') . ' WHERE id=:mypdoid');
		$arr = ['mypdoid' => $id, $column => $value];
		$stmt->execute($arr);
		return $stmt->rowCount();
	}

	public function setFields($table, $id, $kvs)
	{
		if(isset($kvs['id'])) unset($kvs['id']);
		$stmt = $this->prepare('UPDATE ' . $table . ' SET ' . $this->keysToPlaceholders(array_keys($kvs), 'UPDATE') . ' WHERE id=:mypdoid');
		$arr = ['mypdoid' => $id];
		$arr += $kvs;
		$stmt->execute($arr);
		return $stmt->rowCount();
	}

	/**
	 * Positional placeholders for an IN () list, e.g. 3 values => "?,?,?". Keys are ignored; bind array_values() in order.
	 *
	 * @param array|int $values: (required) values to bind, or their count
	 * @return string "NULL" when empty, so "IN (NULL)" still parses and matches nothing
	 */
	public function placeholdersForSqlIn($values)
	{
		$count = is_array($values) ? count($values) : (int)$values;
		if($count < 1) return 'NULL';
		return $this->keysToPlaceholders(array_fill(0, $count, null), 'IN');
	}

	/**
	 * Placeholders from column keys. SELECT: "a=:a AND b=:b", UPDATE: "a=:a, b=:b", IN: "?,?" (keys ignored).
	 * Keys are interpolated as column names; never pass user input as keys.
	 * Contract: count($keys) <= 65,535 (max parameters for a prepared statement in MySQL)
	 *
	 * @param array $keys: (required) column names, or any list in IN mode
	 * @param string $mode: (optional) SELECT | UPDATE | IN
	 * @param bool $positional: (optional) "a=?" instead of "a=:a", needed when mixing with IN lists
	 * @return string
	 */
	public function keysToPlaceholders($keys, $mode = 'SELECT', $positional = false)
	{
		if($mode === 'IN')
		{
			return implode(',', array_fill(0, count($keys), '?'));
		}

		$d = array_map(function($k) use ($positional) {
			return $positional ? "{$k}=?" : "{$k}=:{$k}";
		}, $keys);
		$sep = ($mode === 'SELECT' ? ' AND ' : ', ');
		return implode($sep, $d);
	}

	static function connectAC(#[\SensitiveParameter] $db_config, $read_only = false)
	{
		$host = $db_config['host'];
		if ($read_only && isset($db_config['read_replica_host']))
		{
			$host = $db_config['read_replica_host'];
		}
		$use_ssl = filter_var((string)($db_config['ssl'] ?? ''), FILTER_VALIDATE_BOOLEAN);

		$dsn = "{$db_config['driver']}:host={$host};dbname={$db_config['db']}";
		$driver_opts = [];

		if ($db_config['driver'] === 'mysql')
		{
			$dsn .= ';charset=utf8mb4';
			if ($use_ssl)
			{
				// pdo_mysql ignores ssl_mode in the DSN. Setting a CA or cipher is what turns TLS on,
				// and the connection then fails if the server has no TLS.
				if (!empty($db_config['ssl_ca']))
				{
					$driver_opts[Mysql::ATTR_SSL_CA] = $db_config['ssl_ca'];
					$driver_opts[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
				}
				else
				{
					// Encrypted, but the server's certificate isn't checked
					$driver_opts[Mysql::ATTR_SSL_CIPHER] = 'DEFAULT';
					$driver_opts[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = false;
				}
			}
		}
		elseif ($db_config['driver'] === 'pgsql' && $use_ssl)
		{
			$dsn .= ';sslmode=require';
		}

		try
		{
			$db = new MyPDO($dsn, $db_config['user'], $db_config['pass'], $driver_opts + [
				PDO::ATTR_STATEMENT_CLASS => [MyPDOStatement::class],
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_EMULATE_PREPARES => false,
			]);
			return $db;
		}
		catch(PDOException $e)
		{
			$ssl_note = $use_ssl ? ',ssl=on' : '';
			error_log("Failed to connect to the database server [{$db_config['driver']}:host={$host}{$ssl_note}]. The error message was: {$e->getMessage()}");
			throw new Exception('Failed to connect to the database server. This error has been logged.', 500);
		}
		return false;
	}

	static function connectByDSN($dsn, #[\SensitiveParameter] $db_config, $read_only = false)
	{
		$host = $db_config['host'];
		if ($read_only && isset($db_config['read_replica_host']))
		{
			$host = $db_config['read_replica_host'];
		}
		try
		{
			$db = new MyPDO($dsn, $db_config['user'], $db_config['pass'], [
				PDO::ATTR_STATEMENT_CLASS => [MyPDOStatement::class],
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_EMULATE_PREPARES => false,
			]);
			return $db;
		}
		catch(PDOException $e)
		{
			error_log('Failed to connect to the database server. The error message was: ' . $e->getMessage());
			throw new Exception('Failed to connect to the database server. This error has been logged.', 500);
		}
		return false;
	}
}
