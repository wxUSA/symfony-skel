<?php

declare(strict_types=1);

namespace App\Tests\PHPUtil;

use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use weatherUSA\PHPUtil\MyPDO;
use weatherUSA\PHPUtil\MyPDOStatement;

#[RequiresPhpExtension('pdo_sqlite')]
class MyPDOStatementTest extends TestCase
{
	private function query(string $columns): MyPDOStatement
	{
		$db = new MyPDO('sqlite::memory:', null, null, [
			PDO::ATTR_STATEMENT_CLASS => [MyPDOStatement::class],
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		]);
		return $db->query("SELECT $columns FROM (SELECT 5 AS id, 'a' AS name UNION SELECT 7, 'b') ORDER BY id");
	}

	public function testFetchAllModesAndCount(): void
	{
		$stmt = $this->query('id, name');
		$this->assertSame([['id' => 5, 'name' => 'a'], ['id' => 7, 'name' => 'b']], $stmt->fetchAll());
		$this->assertSame(2, $stmt->count);
		$this->assertSame(['a', 'b'], $this->query('id, name')->fetchAll(PDO::FETCH_COLUMN, 1));
		$this->assertSame([5 => 'a', 7 => 'b'], $this->query('id, name')->fetchAll(PDO::FETCH_KEY_PAIR));
		$this->assertSame(['5a', '7b'], $this->query('id, name')->fetchAll(PDO::FETCH_FUNC, fn($id, $name) => $id . $name));
		$this->assertSame('a', $this->query('id, name')->fetchAll(PDO::FETCH_CLASS, \stdClass::class)[0]->name);
	}

	public function testKeyedFetches(): void
	{
		$this->assertSame('b', $this->query('id, name')->fetchAllWithId()[7]['name']);
		$this->assertSame([5 => 'a', 7 => 'b'], $this->query('id, name')->fetchAsKeyValue());
		$this->assertSame(['a' => 'a', 'b' => 'b'], $this->query('name')->fetchAsKeyValue());
	}
}
