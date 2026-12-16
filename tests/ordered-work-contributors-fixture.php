<?php
declare(strict_types=1);

// The fixture server must use a disposable local database. Never run against a catalog database.
require dirname(__DIR__) . '/app/common.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$connection = db();
if ($connection->query('SELECT DATABASE()')->fetchColumn() !== 'rc1658'
    || (int) $connection->query('SELECT @@port')->fetchColumn() !== 18536) {
    throw new RuntimeException('Expected the isolated rc1658 database on port 18536.');
}
if (($argv[1] ?? '') === '--verify-rollback') {
    foreach (['review', 'publisher', 'public-library', 'website-publication'] as $file) {
        require_once dirname(__DIR__) . "/app/$file.php";
    }
    $scope = ['website'=>true, 'preview'=>false, 'country'=>'PH', 'language'=>'en',
        'now'=>(string) $connection->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), 'connection'=>$connection];
    $approval = $connection->query('SELECT * FROM website_owner_approvals WHERE id=5961')->fetch();
    $before = webPublicQuotes($scope, 'quote', 4098)[0];
    if (webLibraryCredit($scope, 1611, 'author') !== null
        || webLegacyWorkAttributionQuote($scope, 1611) !== 4098
        || $before['work_attribution']['source_byline'] !== 'Callie R. Chappell, Louis J. Muglia') {
        throw new RuntimeException('The active mapping did not resolve as expected.');
    }
    $connection->beginTransaction();
    try {
        foreach (['website_work_author_aliases', 'website_work_contributors', 'website_work_attribution'] as $table) {
            $connection->exec("DELETE FROM $table WHERE work_id=3152");
        }
        $oldName = 'Callie R. Chappell and Louis J. Muglia';
        $restored = webPublicQuotes($scope, 'quote', 4098)[0];
        $unrelated = webPublicQuotes($scope, 'quote', 91001)[0];
        if (webLibraryCredit($scope, 1611, 'author') !== $oldName
            || webLegacyWorkAttributionQuote($scope, 1611) !== null
            || $restored['author'] !== $oldName
            || isset($restored['work_attribution'])
            || count($unrelated['work_attribution']['contributors']) !== 3
            || $connection->query('SELECT * FROM website_owner_approvals WHERE id=5961')->fetch() !== $approval) {
            throw new RuntimeException('Rollback did not restore the legacy attribution, or it changed unrelated data.');
        }
    } finally {
        $connection->rollBack();
    }
    echo "Verified scoped rollback and restored the active fixture.\n";
    exit(0);
}
$pairUrl = 'https://journals.plos.org/plosbiology/article?id=10.1371%2Fjournal.pbio.3001992';
$pairTitle = 'Fostering science–art collaborations: A toolbox of resources';
$pairByline = 'Callie R. Chappell, Louis J. Muglia';
$originalApproval = 'Callie R. Chappell and Louis J. Muglia';
$multiUrl = 'https://example.test/ordered-contributors';
$multiByline = 'Zoe Fixture, Amir Fixture and Bo Fixture';

$connection->beginTransaction();
try {
    $connection->exec("INSERT INTO users(id,email,password_hash,role,active)
        VALUES (1,'fixture-1658@example.test','disabled','reviewer',FALSE)");
    $insertAuthor = $connection->prepare('INSERT INTO authors(id,name) VALUES (?,?)');
    foreach ([1611=>$originalApproval, 91001=>'Callie R. Chappell', 91002=>'Louis J. Muglia',
        91003=>'Amir Fixture', 91004=>'Bo Fixture', 91005=>'Zoe Fixture', 91006=>'Speaker Fixture',
        91007=>'Named Group Fixture', 91008=>'First Legacy Fixture', 91009=>'Second Legacy Fixture'] as $id => $name) {
        $insertAuthor->execute([$id, $name]);
    }
    $insertWork = $connection->prepare('INSERT INTO works(id,title) VALUES (?,?)');
    $insertQuote = $connection->prepare("INSERT INTO quotes(id,exact_text,created_by,author_id,work_id,source_dataset)
        VALUES (?,?,1,?,?,'Modern Voices')");
    $insertSource = $connection->prepare('INSERT INTO sources(id,title,canonical_url,work_id) VALUES (?,?,?,?)');
    $approval = $connection->prepare("INSERT INTO website_owner_approvals
        (id,quote_id,register_revision,authorization_message_id,input_sha256,intake_text_sha256,approved_text,
        display_attribution,author_id,work_id,source_id,source_title,source_url,evidence)
        VALUES (?,?,'fixture-1658',1,UNHEX(SHA2(?,256)),UNHEX(SHA2(?,256)),?,?,?,?,?,?,?,?)");
    $publish = $connection->prepare("INSERT INTO website_owner_publication_events(quote_id,approval_id,operation,actor,occurred_at)
        VALUES (?,?,'publish','fixture','2020-01-01')");
    $tag = $connection->prepare("INSERT INTO quote_categories(quote_id,category_id) VALUES (?,'creativity')");
    foreach ([
        [4098,3152,1611,5961,$pairTitle,$pairUrl,$originalApproval,'In expanding who we consider science practitioners, we can embrace the creativity we all carry.'],
        [91001,91001,91006,91001,'Ordered contributor fixture',$multiUrl,'Speaker Fixture','The named speaker is separate from the work contributors.'],
        [91002,91002,91007,91002,'Named group fixture','https://example.test/named-group','Named Group Fixture','A group is an author in its own right.'],
        [91003,91003,91008,91003,'Legacy pair fixture','https://example.test/legacy-pair','First Legacy Fixture and Second Legacy Fixture','Existing two-author approvals remain available.'],
    ] as [$quoteId,$workId,$authorId,$approvalId,$title,$url,$attribution,$quote]) {
        $insertWork->execute([$workId,$title]);
        $insertSource->execute([$workId,$title,$url,$workId]);
        $insertQuote->execute([$quoteId,$quote,$authorId,$workId]);
        $evidence = jsonValue(['independent_record'=>['source_type'=>'Science and technology']]);
        $approval->execute([$approvalId,$quoteId,$quote,$quote,$quote,$attribution,$authorId,$workId,$workId,$title,$url,$evidence]);
        $publish->execute([$quoteId,$approvalId]);
        $tag->execute([$quoteId]);
    }
    $connection->exec("INSERT INTO website_owner_approval_coauthor(approval_id,author_id,primary_credit,coauthor_credit)
        VALUES (91003,91009,'First Legacy Fixture','Second Legacy Fixture')");
    $credit = $connection->prepare('INSERT INTO website_work_attribution(work_id,source_url,source_byline) VALUES (?,?,?)');
    $contributor = $connection->prepare('INSERT INTO website_work_contributors(work_id,position,author_id) VALUES (?,?,?)');
    $credit->execute([3152,$pairUrl,$pairByline]);
    $credit->execute([91001,$multiUrl,$multiByline]);
    foreach ([3152 => [91001,91002], 91001 => [91005,91003,91004]] as $work => $authors) {
        foreach ($authors as $offset => $author) {
            $contributor->execute([$work,$offset + 1,$author]);
        }
    }
    $connection->exec('INSERT INTO website_work_author_aliases(author_id,work_id) VALUES (1611,3152)');
    $connection->commit();
} finally {
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }
}
echo "Seeded ordered work contributors in rc1658.\n";
