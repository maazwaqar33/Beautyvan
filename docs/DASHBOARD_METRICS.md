# Dashboard metrics

Apply tenant and role scope before aggregating. Date filters use Stockholm calendar boundaries converted to UTC. Define scope and currency in labels. A valid empty result is zero. Unavailable metrics use an explicit unavailable state.

| Metric | Calculation and date basis | View |
|---|---|---|
| Bookings and status | Count appointments starting in the selected interval, grouped by current status. Report historical transitions separately. | Overview and activity |
| Cancelled and no-show rates | Status counts divided by all scheduled appointments in the filtered interval. An empty denominator is unavailable. | Quality report |
| Booked value | Sum stored booked price snapshots for the filtered appointments. | Revenue report |
| Mock deposits and refunds | Separate sums from settled simulator events in their event-time intervals. | Deposit report |
| Externally recorded revenue | Sum confirmed external amounts by recorded realization date, when supported. | Revenue report |
| Utilization | Booked minutes intersecting available working minutes, divided by those available minutes. | Van and staff reports |
| Services and customers | Group service snapshots. Count new or returning customers based on the first recorded completed visit. | Service and customer reports |
| Consultation and notifications | Count appointment and delivery outcome records in the applicable date window. | Operations |

Validate aggregate values against deterministic fixtures, check authorized drill-down reconciliation and include a table alternative with each interactive chart.
