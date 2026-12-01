<?php

declare(strict_types=1);

use App\Entity\Booking;
use App\Exception\BusinessRuleViolation;
use App\Kernel;
use App\Service\{
    AvailabilityService, BookingService, PaymentService, PaymentSimulator,
    PricingService, SuccessfulPaymentSimulator, TripTransaction
};
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\MockClock;

$_SERVER["APP_ENV"] = $_ENV["APP_ENV"] = "test";
require dirname(__DIR__).'/bootstrap.php';

function emit(array $value): void
{
    fwrite(STDOUT, json_encode($value, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

try {
    if (PHP_SAPI !== 'cli' || count($argv) !== 7) {
        throw new LogicException('Test worker requires fixture identifiers.');
    }
    $args = array_map('intval', array_slice($argv, 1));
    [$actor, $trip, $from, $to, $hold, $city] = $args;
    $kernel = new Kernel('test', true);
    $kernel->boot();
    $em = $kernel->getContainer()->get('doctrine')->getManager();
    $db = $em->getConnection();
    $identity = $db->fetchAssociative("SELECT DATABASE() AS db, SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS account");
    if ($identity !== ['db' => 'regional_carpooling_test', 'account' => 'regional_carpooling_test']) {
        throw new LogicException('Worker requires the isolated MySQL test account.');
    }
    $db->executeStatement('SET SESSION innodb_lock_wait_timeout = 10');
    $id = (int) $db->fetchOne('SELECT CONNECTION_ID()');
    $sessionIsolation = $db->fetchOne('SELECT @@SESSION.transaction_isolation');
    emit(['event' => 'starting', 'connection' => $id, 'session_isolation' => $sessionIsolation]);
    $simulator = $hold === 1 ? new class ($db, $city) implements PaymentSimulator {
        public function __construct(private readonly Connection $db, private readonly int $city) {}

        public function approve(int $amountCents): bool
        {
            if (!$this->db->isTransactionActive()) {
                throw new LogicException('Payment must execute under the Trip transaction.');
            }
            $query = 'SELECT name FROM city WHERE id = ?';
            emit(['event' => 'holding', 'probe' => $this->db->fetchOne($query, [$this->city])]);
            $read = [STDIN];
            $write = $except = null;
            if (stream_select($read, $write, $except, 12) !== 1 || trim((string) fgets(STDIN)) !== 'commit') {
                throw new RuntimeException('Coordinator did not release the worker.');
            }
            emit(['event' => 'resumed', 'probe' => $this->db->fetchOne($query, [$this->city])]);

            return true;
        }
    } : new SuccessfulPaymentSimulator();
    $clock = new MockClock('2026-12-01T12:00:01Z');
    $bookings = $em->getRepository(Booking::class);
    $service = new BookingService(
        new TripTransaction($em), new AvailabilityService($bookings, $clock),
        new PricingService(), new PaymentService($em, $simulator), $em, $clock,
    );
    try {
        $booking = $service->reserve($actor, $trip, $from, $to, 1);
        $result = ['status' => 'committed', 'booking' => $booking->getId()];
    } catch (BusinessRuleViolation $exception) {
        $result = ['status' => $exception->reason->value];
    }
    emit(['event' => 'result', 'session_isolation' => $db->fetchOne('SELECT @@SESSION.transaction_isolation')] + $result);
    $kernel->shutdown();
    exit(0);
} catch (Throwable $exception) {
    emit(['event' => 'unexpected', 'type' => get_class($exception)]);
    exit(2);
}
