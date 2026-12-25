<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

require_once __DIR__ . '/../config/database.php';

$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$globalLockName = 'slefas_budget_reminders_' . date('Ymd');
$globalLockAcquired = false;
$sentCount = 0;
$skippedCount = 0;
$failureCount = 0;

try {
    $globalLockQuery = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
    $globalLockQuery->execute(['lock_name' => $globalLockName]);
    $globalLockAcquired = (int) $globalLockQuery->fetchColumn() === 1;

    if (!$globalLockAcquired) {
        throw new RuntimeException('Another budget reminder run is already active.');
    }

    $studentsQuery = $pdo->query(
        "SELECT user_id
         FROM users
         WHERE role = 'student'
           AND account_status = 'active'
         ORDER BY user_id"
    );
    $studentIds = $studentsQuery->fetchAll(PDO::FETCH_COLUMN);

    $budgetLockQuery = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
    $releaseBudgetLockQuery = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
    $budgetCheckQuery = $pdo->prepare(
        'SELECT budget_id
         FROM budgets
         WHERE user_id = :user_id
           AND budget_month = :budget_month
         LIMIT 1'
    );
    $reminderCheckQuery = $pdo->prepare(
        "SELECT notification_id
         FROM notifications
         WHERE user_id = :user_id
           AND notification_type = 'budget_reminder'
           AND scheduled_for = :scheduled_for
         LIMIT 1"
    );
    $insertReminderQuery = $pdo->prepare(
        "INSERT INTO notifications
            (user_id, notification_type, message, scheduled_for, reference_month)
         VALUES
            (:user_id, 'budget_reminder', :message, :scheduled_for, :reference_month)"
    );

    $monthLabel = (new DateTimeImmutable($monthStart))->format('F Y');

    foreach ($studentIds as $studentIdValue) {
        $studentId = (int) $studentIdValue;
        $budgetLockName = 'slefas_budget_' . $studentId . '_' . date('Ym');
        $budgetLockAcquired = false;

        try {
            $budgetLockQuery->execute(['lock_name' => $budgetLockName]);
            $budgetLockAcquired = (int) $budgetLockQuery->fetchColumn() === 1;

            if (!$budgetLockAcquired) {
                $failureCount++;
                error_log('SLEFAS budget reminder skipped: could not acquire student budget lock for user ID ' . $studentId . '.');
                continue;
            }

            $budgetCheckQuery->execute([
                'user_id' => $studentId,
                'budget_month' => $monthStart,
            ]);
            if ($budgetCheckQuery->fetchColumn() !== false) {
                $skippedCount++;
                continue;
            }

            $reminderCheckQuery->execute([
                'user_id' => $studentId,
                'scheduled_for' => $today,
            ]);
            if ($reminderCheckQuery->fetchColumn() !== false) {
                $skippedCount++;
                continue;
            }

            $insertReminderQuery->execute([
                'user_id' => $studentId,
                'message' => 'You have not set a budget for ' . $monthLabel . '. Create a monthly budget to track your spending.',
                'scheduled_for' => $today,
                'reference_month' => $monthStart,
            ]);
            $sentCount++;
        } catch (PDOException $exception) {
            $failureCount++;
            error_log('SLEFAS budget reminder failed for user ID ' . $studentId . ': ' . $exception->getMessage());
        } finally {
            if ($budgetLockAcquired) {
                try {
                    $releaseBudgetLockQuery->execute(['lock_name' => $budgetLockName]);
                } catch (PDOException $exception) {
                    $failureCount++;
                    error_log('SLEFAS budget reminder lock release failed for user ID ' . $studentId . ': ' . $exception->getMessage());
                }
            }
        }
    }

    echo 'Budget reminder task completed. Sent: ' . $sentCount
        . '; skipped: ' . $skippedCount
        . '; failed: ' . $failureCount
        . '.' . PHP_EOL;

    if ($failureCount > 0) {
        exit(1);
    }
} catch (PDOException $exception) {
    error_log('SLEFAS budget reminder task failed: ' . $exception->getMessage());
    fwrite(STDERR, 'Budget reminder task failed. Check the PHP error log.' . PHP_EOL);
    exit(1);
} catch (RuntimeException $exception) {
    error_log('SLEFAS budget reminder task failed: ' . $exception->getMessage());
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
} finally {
    if ($globalLockAcquired) {
        try {
            $releaseGlobalLock = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $releaseGlobalLock->execute(['lock_name' => $globalLockName]);
        } catch (PDOException $exception) {
            error_log('SLEFAS budget reminder global lock release failed: ' . $exception->getMessage());
        }
    }
}
