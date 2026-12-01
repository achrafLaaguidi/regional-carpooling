<?php

declare(strict_types=1);

use App\Admin\DraftWriter;
use App\Entity\{Booking, Trip};
use App\Exception\BusinessRuleViolation;
use App\Kernel;
use App\Service\{
    AvailabilityService, BookingService, CancellationService, PaymentService, PaymentSimulator, PricingService,
    ReviewService, SuccessfulPaymentSimulator, TripLifecycleService, TripTransaction
};
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
require dirname(__DIR__).'/bootstrap.php';

function emit(array $event): void
{
    fwrite(STDOUT, json_encode($event, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

function receive(): string
{
    $read = [STDIN];
    $write = $except = null;
    if (stream_select($read, $write, $except, 12) !== 1 || ($line = fgets(STDIN)) === false) {
        throw new RuntimeException('Worker pipe closed or timed out.');
    }

    return trim($line);
}

// Mirror the deletion pre-check at the DB boundary so the coordinator can
// stop precisely between a clean read and the restrictive FK check.
function deleteCity(Connection $db, int $city): void
{
    emit(['event' => 'delete_check', 'references' => $db->fetchOne('SELECT COUNT(*) FROM trip_stop WHERE city_id = ?', [$city])]);
    if (receive() !== 'delete') {
        throw new RuntimeException('Delete barrier not released.');
    }
    $db->delete('city', ['id' => $city]);
}

try {
    if (PHP_SAPI !== 'cli' || count($argv) !== 2) {
        throw new LogicException('Test worker requires a fixture operation.');
    }
    [$operation, $actor, $tripId, $arguments, $time, $pauseClock, $gate, $lockTimeout] = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
    $kernel = new Kernel('test', true);
    $kernel->boot();
    $em = $kernel->getContainer()->get('doctrine')->getManager();
    $db = $em->getConnection();
    $identity = $db->fetchAssociative("SELECT DATABASE() AS db, SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS account");
    if ($identity !== ['db' => 'regional_carpooling_test', 'account' => 'regional_carpooling_test']) {
        throw new LogicException('Worker requires the isolated MySQL test account.');
    }
    $oldTimeout = (int) $db->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout');
    $db->executeStatement('SET SESSION innodb_lock_wait_timeout = '.(int) $lockTimeout);
    $isolation = $db->fetchOne('SELECT @@SESSION.transaction_isolation');
    emit(['event' => 'starting', 'connection' => (int) $db->fetchOne('SELECT CONNECTION_ID()'), 'isolation' => $isolation, 'php' => PHP_VERSION]);
    if ($gate && receive() !== 'go') {
        throw new RuntimeException('Worker start barrier not released.');
    }
    $clock = new class ($time, $pauseClock) implements ClockInterface {
        public function __construct(private string $time, private bool $pause) {}

        public function now(): DateTimeImmutable
        {
            if ($this->pause) {
                $this->pause = false;
                emit(['event' => 'clock', 'initial' => $this->time]);
                $this->time = receive();
            }

            return new DateTimeImmutable($this->time);
        }
    };
    $transactions = new TripTransaction($em);
    $bookings = $em->getRepository(Booking::class);
    $simulator = new SuccessfulPaymentSimulator();
    if ($operation === 'deadlock_booking') {
        $simulator = new class ($db, $arguments[3], $arguments[4]) implements PaymentSimulator {
            private int $calls = 0;

            public function __construct(private readonly Connection $db, private readonly int $probe, private readonly int $blocker) {}

            public function approve(int $amountCents): bool
            {
                $this->db->update('city', ['name' => 'Uncommitted deadlock probe'], ['id' => $this->probe]);
                emit(['event' => 'deadlock_probe', 'calls' => ++$this->calls]);
                $this->db->fetchOne('SELECT id FROM city WHERE id = ? FOR UPDATE', [$this->blocker]);

                return true;
            }
        };
    }
    $payments = new PaymentService($em, $simulator);
    $booking = new BookingService($transactions, new AvailabilityService($bookings, $clock), new PricingService(), $payments, $em, $clock);
    $cancel = new CancellationService($transactions, $bookings, $payments, $clock);
    $lifecycle = new TripLifecycleService($transactions, $bookings, $payments, $clock);
    $review = new ReviewService($transactions, $bookings, $em, $clock);
    $result = ['status' => 'committed'];
    try {
        match ($operation) {
            'book', 'deadlock_booking' => $result['id'] = $booking->reserve($actor, $tripId, ...array_slice($arguments, 0, 3))->getId(),
            'book_request' => $result['id'] = $booking->reserve($actor, $tripId, ...$arguments)->getId(),
            'passenger' => $result['refund'] = $cancel->cancelPassengerBooking($actor, ...$arguments),
            'driver' => $cancel->cancelDriverTrip($actor, $tripId, ...$arguments),
            'publish', 'start', 'complete' => $lifecycle->{$operation}($actor, $tripId),
            'review' => $result['id'] = $review->submitReview($actor, ...$arguments)->getId(),
            'draft', 'draft_price' => (new DraftWriter($transactions))->write($em->find(Trip::class, $tripId), static function (Trip $trip) use ($clock, $arguments, $operation): void {
                if ($operation === 'draft_price') {
                    $trip->getSegments()[0]->reviseDraftPricing($arguments[0], null);
                } else {
                    $trip->reviseDraftCapacity($arguments[0], $clock->now());
                }
            }),
            'delete_city' => deleteCity($db, $arguments[0]),
            default => throw new LogicException('Unknown test operation.'),
        };
    } catch (BusinessRuleViolation $exception) {
        $result = ['status' => $exception->reason->value, 'cause' => $exception->getPrevious() === null ? null : get_class($exception->getPrevious())];
    } catch (ForeignKeyConstraintViolationException $exception) {
        if ($operation !== 'delete_city') {
            throw $exception;
        }
        $result = ['status' => 'referenced_city', 'sql_error' => $exception->getCode()];
    } catch (AccessDeniedException) {
        $result = ['status' => 'draft_access_denied'];
    } finally {
        $active = $db->isTransactionActive();
        $db->executeStatement('SET SESSION innodb_lock_wait_timeout = '.$oldTimeout);
    }
    emit(['event' => 'result', 'active' => $active, 'isolation' => $db->fetchOne('SELECT @@SESSION.transaction_isolation'),
        'timeout_restored' => $oldTimeout === (int) $db->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout')] + $result);
    $kernel->shutdown();
    exit(0);
} catch (Throwable $exception) {
    emit(['event' => 'unexpected', 'type' => get_class($exception)]);
    exit(2);
}
