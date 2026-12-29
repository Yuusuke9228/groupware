<?php
use PHPUnit\Framework\TestCase;
use Services\WebAppQuery;

final class WebAppQueryTest extends TestCase
{
    private PDO $db;
    public function testRelationInsertFailureRestoresPreviousTargets(): void
    {
        require_once __DIR__.'/../../Models/WebDatabase.php';
        $dbClass = new ReflectionClass(Core\Database::class);
        $db = $dbClass->newInstanceWithoutConstructor();
        $dbClass->getProperty('pdo')->setValue($db,$this->db);
        $modelClass = new ReflectionClass(Models\WebDatabaseRecord::class);
        $model = $modelClass->newInstanceWithoutConstructor();
        $modelClass->getProperty('db')->setValue($model,$db);
        $this->db->exec("ALTER TABLE web_database_relations ADD COLUMN sort_order INTEGER;
            CREATE TRIGGER fail_insert BEFORE INSERT ON web_database_relations
            BEGIN SELECT RAISE(ABORT,'simulated failure'); END;");
        try {
            $model->saveRelations(2,2,[5],1);
            self::fail('Expected write failure');
        } catch (PDOException $e) {
            self::assertStringContainsString('simulated failure',$e->getMessage());
        }
        self::assertFalse($this->db->inTransaction());
        self::assertEquals(1,$this->db->query('SELECT target_record_id FROM web_database_relations WHERE source_record_id=2')->fetchColumn());
    }


    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->exec('CREATE TABLE web_databases(id INTEGER,name,creator_id INTEGER,is_public INTEGER);
            CREATE TABLE web_database_fields(id INTEGER,database_id INTEGER,name,type,relation_database_id,sort_order);
            CREATE TABLE web_database_records(id INTEGER,database_id INTEGER,creator_id);
            CREATE TABLE web_database_relations(source_record_id INTEGER,source_field_id INTEGER,target_record_id,target_database_id);
            CREATE TABLE web_database_record_data(id INTEGER PRIMARY KEY,record_id,field_id,value);
            CREATE TABLE web_database_permissions(database_id,target_type,target_id INTEGER);
            CREATE TABLE user_organizations(user_id INTEGER,organization_id);');
        $this->db->exec(file_get_contents(__DIR__.'/../e2e/webdb-fixture.sql'));
    }

    public function testAdminSeesPrivateDatabaseWithoutGrant(): void
    {
        $this->db->exec('UPDATE web_databases SET is_public=0');
        self::assertCount(0, (new WebAppQuery($this->db, 999, false))->catalog());
        self::assertCount(3, (new WebAppQuery($this->db, 999, true))->catalog());
    }

    public function testForwardReverseAndBranch(): void
    {
        $q = new WebAppQuery($this->db, 9, false);
        $path = [
            ['db'=>3,'columns'=>[5]],
            ['db'=>2,'columns'=>[3],'parent'=>0,'kind'=>'forward','left'=>4],
            ['db'=>1,'columns'=>[1],'parent'=>1,'kind'=>'forward','left'=>2],
            ['db'=>3,'columns'=>[5],'parent'=>1,'kind'=>'reverse','right'=>4],
        ];
        $rows = $q->run($path)['rows'];
        self::assertCount(4,$rows);
        self::assertSame('青空商事',$rows[0][5]);
        self::assertSame('8000',$rows[1][7]);
    }

    public function testKeysAndMissingMatches(): void
    {
        $this->db->exec("UPDATE web_database_record_data SET value='青空商事' WHERE field_id=3");
        $q = new WebAppQuery($this->db, 9, false);
        $nodes = [
            ['db'=>1,'columns'=>[1]],
            ['db'=>2,'columns'=>[3],'parent'=>0,'kind'=>'key','left'=>1,'right'=>3],
        ];
        self::assertNull($q->run($nodes)['rows'][1][2]);
        $nodes[1]['required']=true;
        self::assertCount(1,$q->run($nodes)['rows']);
    }

    public function testPermissionsAreRechecked(): void
    {
        $this->db->exec("UPDATE web_databases SET is_public=0 WHERE id=2;
            INSERT INTO web_database_permissions VALUES(2,'organization',7);
            INSERT INTO user_organizations VALUES(9,7)");
        self::assertCount(3,(new WebAppQuery($this->db,9,false))->catalog());
        $q = new WebAppQuery($this->db,8,false);
        self::assertCount(2,$q->catalog());
        self::assertArrayNotHasKey('target',$q->catalog()[3]['fields'][4]);
        $this->expectException(InvalidArgumentException::class);
        $q->run([['db'=>2,'columns'=>[]]]);
    }

    public function testFilters(): void
    {
        $q = new WebAppQuery($this->db,9,false);
        $node = ['db'=>3,'columns'=>[5],'filter'=>['field'=>5,'op'=>'>=','value'=>'10000']];
        self::assertSame('12000',$q->run([$node])['rows'][0][1]);
        $node['filter']=['field'=>5,'op'=>'contains','value'=>'800'];
        self::assertSame('8000',$q->run([$node])['rows'][0][1]);
        $node['filter']['op']='=';
        self::assertSame([],$q->run([$node])['rows']);
    }

    public function testInvalidPaths(): void
    {
        $q = new WebAppQuery($this->db,9,false);
        $root = ['db'=>1,'columns'=>[]];
        foreach ([[],array_fill(0,13,$root),[['db'=>1,'columns'=>[3]]],
            [$root,$root+['parent'=>1,'kind'=>'key','left'=>0,'right'=>0]],
            [$root,$root+['parent'=>0,'kind'=>'reverse','right'=>2]]] as $nodes) {
            try {
                $q->run($nodes);
                self::fail('Invalid join accepted');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testNoPartialAggregates(): void
    {
        $this->db->exec('WITH RECURSIVE seq(x) AS (SELECT 10 UNION ALL SELECT x+1 FROM seq WHERE x<2010)
            INSERT INTO web_database_records SELECT x,1,1 FROM seq');
        $this->expectException(LengthException::class);
        (new WebAppQuery($this->db,9,false))->run([['db'=>1,'columns'=>[]]]);
    }
}
