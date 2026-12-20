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

The overview compares the selected Stockholm dates with the immediately preceding interval of equal length. Each percentage is the change divided by the earlier count or amount. When the earlier value is zero the card shows that value instead of a percentage. Upcoming visits are the first five scheduled visits from now through the sixth following calendar day. Branch completion rate divides completed visits by all bookings in the interval. Staff and vehicle counts on the comparison page count active records at query time.

The current admin report filters by appointment start date. It excludes cancelled bookings from booked value and shows simulated deposits and refunds linked to the selected appointments. It displays external revenue as unavailable. The notification table groups scheduled appointment jobs by their scheduled delivery date and current state. Net utilization, customer cohort counts and dedicated payment event-date reporting remain pending.
