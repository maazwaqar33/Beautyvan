<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use BeautyVan\Identity\AdminRole;
use BeautyVan\Operations\AppointmentNotifications;
use BeautyVan\Operations\AppointmentRange;
use BeautyVan\Operations\Appointments;
use BeautyVan\Operations\Catalogue;
use BeautyVan\Operations\Dispatch;
use BeautyVan\Operations\Input;
use BeautyVan\Operations\MockPayments;
use BeautyVan\Operations\OperationalError;
use BeautyVan\Operations\Reports;
use BeautyVan\Operations\Reservations;
use BeautyVan\Operations\ServiceZones;
use BeautyVan\Operations\StockholmTime;
use BeautyVan\Operations\Store;
use Closure;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Interfaces\RouteCollectorProxyInterface;

final readonly class OperationsRoutes
{
    private const OPERATE = [AdminRole::Owner, AdminRole::Operations, AdminRole::Reception];
    private const CONFIGURE = [AdminRole::Owner, AdminRole::Operations];
    private const REPORT = [AdminRole::Owner, AdminRole::Operations, AdminRole::Accountant];

    /** @param Closure(Request, bool): Store $open */
    public function __construct(private Closure $open)
    {
    }

    /** @param RouteCollectorProxyInterface<\Psr\Container\ContainerInterface|null> $routes */
    public function mount(RouteCollectorProxyInterface $routes): void
    {
        $routes->group('/operations', function (RouteCollectorProxyInterface $group): void {
            $group->get('/data', $this->data(...));
            $group->post('/records/{resource}', $this->create(...));
            $group->put('/records/{resource}/{id:[0-9]+}', $this->edit(...));
            $group->put('/policy', $this->policy(...));
            $group->get('/appointments', $this->calendar(...));
            $group->post('/appointments', $this->createAppointment(...));
            $group->post('/availability', $this->availability(...));
            $group->put('/appointments/{id:[0-9]+}', $this->editAppointment(...));
            $group->post('/appointments/{id:[0-9]+}/status', $this->changeStatus(...));
            $group->post('/appointments/{id:[0-9]+}/payments', $this->payment(...));
            $group->post('/coverage', $this->coverage(...));
            $group->get('/fleet', $this->fleet(...));
            $group->post('/fleet/{id:[0-9]+}/advance', $this->advance(...));
            $group->get('/notifications', $this->notifications(...));
            $group->post('/notifications/{id:[0-9]+}/retry', $this->retry(...));
            $group->get('/branches', $this->branches(...));
            $group->get('/reports', $this->report(...));
            $group->get('/reports.csv', $this->export(...));
            $group->get('/customers/{id:[0-9]+}/export', $this->exportCustomer(...));
            $group->post('/import-check', $this->importCheck(...));
        });
    }

    private function data(Request $request, Response $response): Response
    {
        $store = $this->scope($request, self::OPERATE);
        return JsonResponse::write($response, (new Catalogue($store))->data());
    }

    /** @param array<string, string> $args */
    private function create(Request $request, Response $response, array $args): Response
    {
        return $this->saveRecord($request, $response->withStatus(201), $args['resource'], null);
    }

    /** @param array<string, string> $args */
    private function edit(Request $request, Response $response, array $args): Response
    {
        return $this->saveRecord($request, $response, $args['resource'], (int) $args['id']);
    }

    private function saveRecord(Request $request, Response $response, string $resource, ?int $id): Response
    {
        $roles = $resource === 'customers' ? self::OPERATE : self::CONFIGURE;
        $catalogue = new Catalogue($this->scope($request, $roles, true));
        $key = $catalogue->save($resource, $id, $this->body($request, Catalogue::fields($resource)));
        return JsonResponse::write($response, ['id' => $key]);
    }

    private function policy(Request $request, Response $response): Response
    {
        $catalogue = new Catalogue($this->scope($request, self::CONFIGURE, true));
        $catalogue->savePolicy($this->body($request, Catalogue::fields('policy')));
        return JsonResponse::write($response, $catalogue->policy());
    }

    private function calendar(Request $request, Response $response): Response
    {
        $appointments = $this->appointments($this->scope($request, self::OPERATE));
        $rows = $appointments->list(
            $this->range($request),
            $this->filter($request, 'practitioner'),
            $this->filter($request, 'van'),
            $this->filter($request, 'customer'),
        );
        return JsonResponse::write($response, ['appointments' => $rows]);
    }

    private function createAppointment(Request $request, Response $response): Response
    {
        return $this->saveAppointment($request, $response->withStatus(201), null);
    }

    private function availability(Request $request, Response $response): Response
    {
        $appointments = $this->appointments($this->scope($request, self::OPERATE, true));
        $input = $this->body($request, [...Appointments::FIELDS, 'appointment_id']);
        return JsonResponse::write($response, ['slots' => $appointments->slots(
            $input,
            $input->id('appointment_id', true),
        )]);
    }

    /** @param array<string, string> $args */
    private function editAppointment(Request $request, Response $response, array $args): Response
    {
        return $this->saveAppointment($request, $response, (int) $args['id']);
    }

    private function saveAppointment(Request $request, Response $response, ?int $id): Response
    {
        $appointments = $this->appointments($this->scope($request, self::OPERATE, true));
        $key = $appointments->save($this->body($request, Appointments::FIELDS), $id);
        return JsonResponse::write($response, ['id' => $key]);
    }

    /** @param array<string, string> $args */
    private function changeStatus(Request $request, Response $response, array $args): Response
    {
        $input = $this->body($request, ['version', 'status']);
        $status = $input->choice('status', Reports::STATUSES);
        $roles = in_array($status, ['on_the_way', 'arrived'], true) ? self::CONFIGURE : self::OPERATE;
        $this->dispatch($this->scope($request, $roles, true))->transition(
            (int) $args['id'],
            $status,
            $input->integer('version', 1, 2147483647),
        );
        return $response->withStatus(204);
    }

    /** @param array<string, string> $args */
    private function payment(Request $request, Response $response, array $args): Response
    {
        $store = $this->scope($request, self::CONFIGURE, true);
        $input = $this->body($request, ['operation', 'channel']);
        (new MockPayments($store, $this->appointments($store)))->register(
            (int) $args['id'],
            $input->choice('operation', ['paid', 'declined', 'refunded']),
            $input->choice('channel', ['card', 'swish']),
        );
        return $response->withStatus(204);
    }

    private function coverage(Request $request, Response $response): Response
    {
        $store = $this->scope($request, self::OPERATE, true);
        $input = $this->body($request, ['latitude', 'longitude', 'service_id']);
        $id = $input->integer('service_id', 1, 2147483647);
        $service = (new Reservations($store))->resource('services', $id);
        if ($service['kind'] !== 'treatment') {
            throw new OperationalError('invalid_input', 'Välj en behandling för att testa täckning.');
        }
        $zones = (new ServiceZones($store))->covering(
            $input->coordinate('latitude', 90),
            $input->coordinate('longitude', 180),
            $id,
        );
        return JsonResponse::write($response, ['areas' => $zones]);
    }

    private function fleet(Request $request, Response $response): Response
    {
        return JsonResponse::write($response, ['journeys' => $this->dispatch(
            $this->scope($request, self::CONFIGURE),
        )->active()]);
    }

    /** @param array<string, string> $args */
    private function advance(Request $request, Response $response, array $args): Response
    {
        $this->dispatch($this->scope($request, self::CONFIGURE, true))->advance((int) $args['id']);
        return $response->withStatus(204);
    }

    private function notifications(Request $request, Response $response): Response
    {
        $store = $this->scope($request, self::OPERATE);
        $rows = $store->rows(<<<'SQL'
            SELECT id, appointment_id, state, attempts, available_at,
                JSON_UNQUOTE(JSON_EXTRACT(payload, '$.template')) AS template,
                JSON_UNQUOTE(JSON_EXTRACT(payload, '$.channel')) AS channel
            FROM outbox_jobs WHERE organization_id = :tenant AND appointment_id IS NOT NULL
            ORDER BY id DESC LIMIT 150
            SQL);
        return JsonResponse::write($response, ['messages' => $rows]);
    }

    /** @param array<string, string> $args */
    private function retry(Request $request, Response $response, array $args): Response
    {
        $store = $this->scope($request, self::CONFIGURE, true);
        $store->write(function () use ($store, $args): void {
            $updated = $store->query(<<<'SQL'
                UPDATE outbox_jobs SET state = 'pending', attempts = 0, available_at = UTC_TIMESTAMP(6)
                WHERE organization_id = :tenant AND id = :id AND appointment_id IS NOT NULL AND state = 'dead'
                SQL, ['id' => (int) $args['id']]);
            if ($updated->rowCount() !== 1) {
                throw new OperationalError('missing', 'Det finns inget misslyckat utskick med den referensen.');
            }
            $store->audit('appointment_message_retried');
        });
        return $response->withStatus(204);
    }

    private function branches(Request $request, Response $response): Response
    {
        $store = $this->scope($request, [AdminRole::Owner]);
        if (array_diff(array_keys($request->getQueryParams()), ['first', 'last']) !== []) {
            throw new HttpProblem(400, 'invalid_query', 'Only date filters are accepted.');
        }
        $branches = (new Reports($store))->branches($this->range($request));
        $store->audit('branch_summary_viewed');
        return JsonResponse::write($response, ['branches' => $branches]);
    }

    private function report(Request $request, Response $response): Response
    {
        $store = $this->scope($request, self::REPORT);
        $report = (new Reports($store))->summary(
            $this->range($request),
            $this->filter($request, 'van'),
            $this->filter($request, 'practitioner'),
        );
        $report['van_options'] = $store->rows('SELECT id, name FROM vans WHERE organization_id = :tenant LIMIT 500');
        $report['staff_options'] = $store->rows(
            'SELECT id, display_name AS name FROM staff WHERE organization_id = :tenant LIMIT 500',
        );
        return JsonResponse::write($response, $report);
    }

    private function export(Request $request, Response $response): Response
    {
        $store = $this->scope($request, self::REPORT);
        $response->getBody()->write((new Reports($store))->csv(
            $this->range($request),
            $this->filter($request, 'van'),
            $this->filter($request, 'practitioner'),
        ));
        $store->audit('operation_report_exported');
        return $response->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="beautyvan-bookings.csv"');
    }

    /** @param array<string, string> $args */
    private function exportCustomer(Request $request, Response $response, array $args): Response
    {
        $store = $this->scope($request, self::CONFIGURE);
        $id = (int) $args['id'];
        $customer = $store->row(<<<'SQL'
            SELECT display_name, email, phone, marketing, consent_at
            FROM customers WHERE organization_id = :tenant AND id = :id
            SQL, ['id' => $id]) ?? throw new OperationalError('missing', 'Kunden finns inte.');
        $result = [
            'customer' => $customer,
            'bookings' => $store->rows(<<<'SQL'
                SELECT service_name, starts_at, status, booked_ore FROM appointments
                WHERE organization_id = :tenant AND customer_id = :id ORDER BY starts_at DESC
                SQL, ['id' => $id]),
            'consent' => $store->rows(<<<'SQL'
                SELECT granted, recorded_at FROM customer_consent
                WHERE organization_id = :tenant AND customer_id = :id ORDER BY recorded_at DESC
                SQL, ['id' => $id]),
        ];
        $store->audit('operation_customer_exported');
        return JsonResponse::write($response, $result)
            ->withHeader('Content-Disposition', 'attachment; filename="beautyvan-customer.json"');
    }

    private function importCheck(Request $request, Response $response): Response
    {
        $store = $this->scope($request, self::CONFIGURE, true);
        $rows = $this->body($request, ['records'])->list('records', 20);
        $seen = [];
        $result = [];
        foreach ($rows as $index => $row) {
            $entry = $row instanceof \stdClass ? get_object_vars($row) : [];
            $email = strtolower(trim(is_string($entry['email'] ?? null) ? $entry['email'] : ''));
            $name = trim(is_string($entry['name'] ?? null) ? $entry['name'] : '');
            if (
                $name === '' || mb_strlen($name) > 160 || !str_ends_with($email, '.test')
                || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            ) {
                $status = 'invalid';
            } elseif ($this->duplicateContact($store, $seen, $email)) {
                $status = 'duplicate';
            } else {
                $seen[] = $email;
                $status = 'valid';
            }
            $result[] = ['row' => $index + 1, 'status' => $status];
        }
        return JsonResponse::write($response, ['records' => $result]);
    }

    /** @param list<string> $seen */
    private function duplicateContact(Store $store, array $seen, string $email): bool
    {
        return in_array($email, $seen, true) || $store->row(
            'SELECT id FROM customers WHERE organization_id = :tenant AND email = :email',
            ['email' => $email],
        ) !== null;
    }

    private function range(Request $request): AppointmentRange
    {
        $query = $request->getQueryParams();
        $today = (new DateTimeImmutable('now', StockholmTime::local()))->format('Y-m-d');
        $first = $query['first'] ?? $today;
        $last = $query['last'] ?? $first;
        if (!is_string($first) || !is_string($last)) {
            throw new OperationalError('invalid_input', 'Datumintervallet är ogiltigt.');
        }
        return new AppointmentRange($first, $last);
    }

    private function filter(Request $request, string $field): ?int
    {
        $value = $request->getQueryParams()[$field] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1) {
            throw new OperationalError('invalid_input', 'Välj en giltig resurs för filtret.');
        }
        return (int) $value;
    }

    /** @param list<string> $fields */
    private function body(Request $request, array $fields): Input
    {
        return new Input(JsonRequest::object($request, $fields));
    }

    /** @param list<AdminRole> $roles */
    private function scope(Request $request, array $roles, bool $write = false): Store
    {
        $store = ($this->open)($request, $write);
        if (!in_array($store->actor->role, $roles, true)) {
            throw new OperationalError('forbidden', 'Du har inte behörighet till den här funktionen.');
        }
        return $store;
    }

    private function appointments(Store $store): Appointments
    {
        return new Appointments(
            $store,
            new Catalogue($store),
            new Reservations($store),
            new AppointmentNotifications($store),
        );
    }

    private function dispatch(Store $store): Dispatch
    {
        return new Dispatch(
            $store,
            $this->appointments($store),
            new Catalogue($store),
            new AppointmentNotifications($store),
        );
    }
}
