<?php

namespace weatherUSA\PHPUtil;

use \PDO;
use \PDOStatement;
use \Exception;

class MyPDOStatement extends PDOStatement
{
	public $count = 0;

	public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
	{
		$data = parent::fetchAll($mode, ...$args);
		$this->count = count($data);
		return $data;
	}

	public function fetchAllWithId()
	{
		$data = [];
		foreach ($this as $row)
		{
			$id = $row['id'];
			$data[$id] = $row;
		}
		return $data;
	}

	public function fetchAsKeyValue()
	{
		$data = [];
		$c = NULL;
		foreach ($this as $row)
		{
			if ($c === NULL)
			{
				$c = count($row);
				if ($c > 2) throw new Exception('Must have at most 2 columns (key, value) to use fetchAsKeyValue');
			}

			if ($c === 1)
			{
				$col1 = reset($row);
				$data[$col1] = $col1;
			}
			else
			{
				$col1 = reset($row);
				$col2 = next($row);
				$data[$col1] = $col2;
			}
		}
		return $data;
	}
}
