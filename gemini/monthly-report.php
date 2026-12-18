<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Symfony\AI\Platform\Bridge\Gemini\PlatformFactory;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

require_once dirname(__DIR__).'/bootstrap.php';

// Usage: php gemini/monthly-report.php <month 1-12> <year>
$month = (int) ($argv[1] ?? 0);
$year = (int) ($argv[2] ?? 0);
if ($month < 1 || $month > 12 || $year < 2000) {
    fwrite(\STDERR, "Usage: php gemini/monthly-report.php <month 1-12> <year>\n");
    exit(1);
}

$firstDay = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
$lastDay = $firstDay->modify('last day of this month');
$monthName = $firstDay->format('F Y');

$platform = PlatformFactory::create(env('GEMINI_API_KEY'), http_client());
$hours = $platform->invoke('gemini-2.5-flash', new MessageBag(
    Message::forSystem(
        'You are a precise assistant helping users calculate working hours for their monthly reports. '.
        'Provide two numbers for the month and year given by the user: '.
        '1. Total working hours from the 1st day of the month up to and including the 25th day. '.
        '2. Total working hours for the entire calendar month. '.
        'Rules: a standard workday is 8 hours; working days are Monday through Friday; '.
        'exclude Saturdays, Sundays and all official public holidays in Poland. '.
        'Answer with exactly two lines, no markdown and no extra text: '.
        '"Working hours 1-25 <month>: <N> h" and "Working hours in <month>: <N> h".'
    ),
    Message::ofUser('Please calculate the hours for '.$monthName),
))->asText();

$jql = sprintf(
    "assignee = 'wojkaz@boozt.com' AND status in (Done, Closed, Resolved) AND resolved >= '%s' AND resolved <= '%s 23:59'",
    $firstDay->format('Y-m-d'),
    $lastDay->format('Y-m-d'),
);
$command = sprintf(
    'acli jira workitem search --jql %s --fields "key,summary" --paginate --csv',
    escapeshellarg($jql),
);
exec($command, $csvLines, $exitCode);
if (0 !== $exitCode) {
    fwrite(\STDERR, "acli failed:\n".implode("\n", $csvLines)."\n");
    exit(1);
}

$tasks = [];
foreach (array_slice($csvLines, 1) as $line) {
    [$key, $summary] = str_getcsv($line, escape: '');
    $tasks[] = sprintf('- %s %s', $key, $summary);
}

echo trim($hours).\PHP_EOL.\PHP_EOL;
echo sprintf('Completed tasks in %s (%d):', $monthName, \count($tasks)).\PHP_EOL;
echo implode(\PHP_EOL, $tasks).\PHP_EOL;
