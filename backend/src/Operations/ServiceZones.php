<?php

declare(strict_types=1);

namespace BeautyVan\Operations;

final readonly class ServiceZones
{
    public function __construct(private Store $store)
    {
    }

    /** @return array<string, scalar|null> */
    public function values(Input $input): array
    {
        $services = $input->has('service_ids') ? $input->integers('service_ids', 1, 2147483647, 100) : [];
        foreach ($services as $service) {
            $row = $this->store->row(<<<'SQL'
                SELECT id FROM services WHERE organization_id = :tenant AND id = :id AND kind = 'treatment'
                SQL, ['id' => $service]);
            if (!$row) {
                throw new OperationalError('invalid_input', 'Välj behandlingar från det aktuella företaget.');
            }
        }
        $selection = ['service_ids' => json_encode($services, JSON_THROW_ON_ERROR)];
        if (!$input->has('boundary')) {
            $south = $input->coordinate('south', 90);
            $north = $input->coordinate('north', 90);
            $west = $input->coordinate('west', 180);
            $east = $input->coordinate('east', 180);
            if ($south >= $north || $west >= $east) {
                throw new OperationalError('invalid_input', 'Områdets södra och västra gränser måste ligga först.');
            }
            return $selection + compact('south', 'north', 'west', 'east') + ['boundary' => null];
        }

        // Each vertex is a GeoJSON-order coordinate pair. Close the ring only for spatial calculations.
        $points = [];
        foreach ($input->list('boundary', 64) as $pair) {
            if (!is_array($pair) || !array_is_list($pair) || count($pair) !== 2) {
                throw new OperationalError('invalid_input', 'Kontrollera zonens koordinater.');
            }
            $point = new Input(['lng' => $pair[0], 'lat' => $pair[1]]);
            $points[] = [$point->coordinate('lng', 180), $point->coordinate('lat', 90)];
        }
        if (count($points) < 3 || count(array_unique($points, SORT_REGULAR)) !== count($points)) {
            throw new OperationalError('invalid_input', 'Ange minst tre olika hörn utan upprepningar.');
        }
        $ring = [...$points, $points[0]];
        $shape = json_encode(['type' => 'Polygon', 'coordinates' => [$ring]], JSON_THROW_ON_ERROR);
        $valid = $this->store->row(<<<'SQL'
            SELECT ST_IsValid(ST_GeomFromGeoJSON(:shape, 1, 0)) AS valid FROM organizations WHERE id = :tenant
            SQL, ['shape' => $shape]);
        if (!(bool) ($valid['valid'] ?? false)) {
            throw new OperationalError('invalid_input', 'Zonen måste ha en yta och får inte korsa sig själv.');
        }
        return $selection + [
            'boundary' => $shape,
            'south' => min(array_column($points, 1)), 'north' => max(array_column($points, 1)),
            'west' => min(array_column($points, 0)), 'east' => max(array_column($points, 0)),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function covering(float $latitude, float $longitude, int $service): array
    {
        return $this->store->rows(<<<'SQL'
            SELECT id, name FROM service_areas
            WHERE organization_id = :tenant AND active = TRUE
                AND :lat BETWEEN south AND north AND :lng BETWEEN west AND east
                AND (service_ids IS NULL OR JSON_LENGTH(service_ids) = 0
                    OR JSON_CONTAINS(service_ids, CAST(:service AS JSON)))
                AND (boundary IS NULL OR ST_Intersects(ST_GeomFromGeoJSON(boundary, 1, 0), POINT(:x, :y)))
            ORDER BY id
            SQL, ['lat' => $latitude, 'lng' => $longitude, 'service' => (string) $service,
                'x' => $longitude, 'y' => $latitude]);
    }
}
