<?php

use PHPUnit\Framework\TestCase;

final class DbErrorMessageTest extends TestCase
{
    public function testBusinessRuleMessagesFromRepositoriesAreShown(): void
    {
        $this->assertSame('Enrolment is already active.', Db::userMessage(new RuntimeException('Enrolment is already active.')));
    }

    public function testDuplicateAndForeignKeyErrorsAreTranslated(): void
    {
        $this->assertSame('A record with the same unique value already exists.',
            Db::userMessage(new mysqli_sql_exception("Duplicate entry 'x' for key 'email'", 1062)));
        $this->assertSame('This record is linked to other data and cannot be changed this way.',
            Db::userMessage(new mysqli_sql_exception('Cannot delete or update a parent row', 1451)));
    }

    public function testRawSqlErrorsNeverReachTheUser(): void
    {
        $e = new mysqli_sql_exception("Unknown column 'secret_col' in 'field list'", 1054);
        $this->assertSame('Could not save.', Db::userMessage($e, 'Could not save.'));
        $this->assertSame('The operation could not be completed.', Db::userMessage(new Error('Call to undefined function')));
    }

    public function testTriggerMessagesFromMysqlAreShown(): void
    {
        $conn = learnflow_test_db();
        if (!$conn) {
            $this->markTestSkipped('MySQL is not reachable.');
        }

        // Same mechanism as the schema's business-rule triggers.
        $conn->query('DROP PROCEDURE IF EXISTS lf_test_signal');
        $conn->query("CREATE PROCEDURE lf_test_signal() SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Timetable clash: the classroom is already booked'");
        try {
            $conn->query('CALL lf_test_signal()');
            $this->fail('SIGNAL should raise an exception');
        } catch (mysqli_sql_exception $e) {
            $this->assertSame('Timetable clash: the classroom is already booked', Db::userMessage($e));
        } finally {
            $conn->query('DROP PROCEDURE IF EXISTS lf_test_signal');
        }
    }

    public function testRealUnknownColumnErrorIsHidden(): void
    {
        $conn = learnflow_test_db();
        if (!$conn) {
            $this->markTestSkipped('MySQL is not reachable.');
        }
        try {
            $conn->query('SELECT secret_col FROM user_accounts');
            $this->fail('Query should fail');
        } catch (mysqli_sql_exception $e) {
            $this->assertStringNotContainsString('secret_col', Db::userMessage($e));
        }
    }
}
