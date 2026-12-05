Features
Each team member takes one part and owns three features.
Part 1: Routes, fares and revenue
1.       Routes and stops. Store each route as a list of stops in order, with the distance from one stop to the next.

What it is: A route is the path a bus follows, such as "Gabtoli – Motijheel". Each route is stored as a list of stops in a fixed order. Each stop also stores the distance from the stop before it.

Purpose: Almost every other feature needs to know the stop order and the distances. Fares (F2) are calculated from them, passenger load (F3) is counted along them, and delays (F6) are measured at each stop. Without an ordered list of stops, the system could not answer "how far is stop 3 from stop 11?".

How it might look in the website: There would be a list of routes, and clicking one would show its stops from top to bottom, like a vertical line with numbered dots. Each stop would show its distance from the previous stop. There would be buttons to add a stop, remove it, move it up or down, and change a distance.

How it works

The route table stores each route's code and name. The stop table stores each stop's name once, because one stop can be used by many routes.

The route_stop table connects them. Each row says "on route R, at position (seq) N, there is stop S, and it is X km from the previous stop." This kind of table is called a link (or junction) table, because it solves a many-to-many relationship: one route has many stops, and one stop belongs to many routes.

When a stop is added in the middle, the stops after it move one position down. When a stop is removed, the stops after it move one position up, so the numbers stay 1, 2, 3… with no gaps.

2.       Fare calculation. Work out the fare between any two stops on a route from the distance, using a fixed rate per kilometre.

What it is: This is a fare calculator. You choose a route, a boarding stop, a destination stop and a date, and the system tells you the fare. It works out the price from the real distance between the two stops.

Purpose: It gives fair, distance-based prices without anyone writing a fare chart by hand. A passenger going farther pays more, and a very short trip still pays at least the minimum fare. It also keeps old prices correct when the company changes the rate later.

How it might look in the website: There would be a small form with dropdowns for route, "from" stop and "to" stop, plus a date box and a "Calculate" button. The result would show the distance in km, the rate per km and the final fare. There could also be a table of past and current fare rates.

How it works:

The system adds up the distances of every stop after the boarding stop, up to and including the destination. For example, from stop 3 to stop 11, it adds the distances stored at stops 4 to 11.

It looks in the fare_rate table for the rate whose "valid from" and "valid to" dates include the travel date. This means a trip from last month uses last month's price, even if the price has changed since then.

Fare = distance × rate per km. If that is smaller than the minimum fare, the minimum fare is charged instead.

3.       Revenue and passenger load. Show how much each route earned and how full its buses were, by day or month.
What it is: This is a report that shows how much money each route earned, and how full its buses were. You can see the results by day or by month. "Load" means how full a bus was at its busiest moment.

Purpose: Management can see which routes make the most money and which ones make very little. They can also see which routes are overcrowded (they may need more buses) and which are nearly empty (they may need fewer). This helps them make decisions based on real numbers instead of guesses.

How it might look in the website: There would be date filters and a choice of "by day" or "by month". The page would show total revenue, number of trips and number of passengers at the top. Below that, a chart and a table would list each route with its revenue and average load percentage.

How it work:
Each trip in the trip table stores its fare revenue. Revenue per route is found by adding up (SUM) these values and grouping them by route and by day or month.
The stop_arrival table stores how many people got on (boarded) and got off (alighted) at each stop of each trip. Starting from 0, the system adds the boarded count and subtracts the alighted count at every stop, which gives the number of people on board after each stop.
The highest of these numbers is the "peak onboard". Load = peak onboard ÷ bus capacity, so 54 people on a 60-seat bus is a 90% load.

Part 2: Buses, fuel and delays

4.       Buses and maintenance. Record every bus and its services, and list the buses that are due for service by kilometres run or by date.

What it is: This is the list of all the company's buses, with each bus's model, depot (garage) and status. It also keeps a history of every service done on each bus. It automatically lists the buses that are due for a service.

Purpose: The proposal says buses miss their service because nobody counts the kilometres. This feature counts them automatically, so a bus that needs servicing shows up on a list before it causes a problem. It also stops a bus that is under repair from being given a trip.

How it might look in the website: There would be a table of buses showing registration number, model, depot, status (active, maintenance or retired) and kilometres since the last service. A separate "Due for service" list would highlight the buses that need attention. Each bus would have a page to change its status and record a new service.




How it works:

The bus table stores each bus, and the maintenance_log table stores every service with its date and odometer reading (total km on the bus).

Kilometres since the last service = current odometer − odometer at the last service. Days since the last service = today − the last service date.

If either number passes its limit (for example 10,000 km or 90 days), the bus appears on the "due" list. The limits are kept in the settings table, so they can be changed without changing any code.


5.       Fuel and efficiency. Record fuel filled and rank buses by how far they go per litre.

What it is: Every time a bus is filled with fuel, staff record how many litres went in and the odometer reading. From this, the system calculates how many kilometres each bus travels per litre. It then ranks all the buses from most to least efficient.

Purpose: The proposal says fuel records exist but are never analysed, so wasteful buses stay hidden. This feature makes them visible. A bus with a much lower km per litre than the others may need repair or a check-up.

How it might look in the website: There would be a small form to enter a fuel fill (bus, date and time, odometer, litres). Next to it, a ranking chart or table would list the buses from best to worst km per litre. Clicking a bus would show its fuel history.

How it works:

Each fill is saved as a row in the fuel_log table, with the bus, the time, the odometer reading and the litres.

For each fill, the system looks at the previous fill of the same bus and finds the kilometres driven in between (current odometer − previous odometer). In SQL, this "look at the previous row" step uses a function called LAG().

Efficiency = kilometres between fills ÷ litres. The buses are then sorted and given a rank number using RANK().

6.       Delay analysis. Compare scheduled and actual arrival times at each stop and show the stops and hours that are late most often.
What it is: For every trip, the system stores the time the bus was supposed to arrive at each stop and the time it actually arrived. By comparing the two, it finds which stops and which hours of the day are late most often. For example, it can show that "stop 9 is 12 minutes late in the evening rush".

Purpose: Delay records are useless if nobody studies them. This feature turns thousands of arrival times into a clear list of problem places and times. The company can then fix the timetable or add buses where delays are worst.

How it might look in the website: There would be date and route filters at the top, plus the average delay and the percentage of late arrivals. A bar chart would show average delay for each hour of the day. A table would list the worst stop-and-hour combinations, and a colour grid could show delays for each stop at each hour.

How it works:
Each row in the stop_arrival table has a scheduled arrival time and an actual arrival time. Delay = actual time − scheduled time, in minutes.
The system groups these delays by stop and by hour, using GROUP BY. It calculates the average delay and counts how many arrivals were late.
The results are sorted from most delayed to least, so the biggest problems appear at the top. An arrival counts as "late" after a set number of minutes (for example 5), which is stored in the settings table.

Part 3: Scheduling and crew

7.       Trip scheduling. Give each trip a bus and a driver, and refuse any choice that overlaps with another trip of the same bus or driver.

 What it is: This is where a scheduler plans the day's trips. Each trip gets a route, a start time, a bus and a driver. The system refuses any plan that would put the same bus or the same driver on two trips at the same time.

Purpose: The proposal says the same bus or driver can be given two overlapping trips, and nobody notices until the morning. This feature makes that impossible. The database itself checks every new trip before saving it, so clashes are caught immediately.

How it might look in the website: There would be a list of trips for a chosen day, showing the time, route, bus, driver and status. A "New trip" button would open a form to pick the route, date, time, bus and driver. If the plan breaks a rule, a clear red message would explain why it was refused.

How it works:
A new trip is saved as a row in the trip table, with its route, bus, driver, start time and end time.
Before the row is saved, a trigger (a small program MySQL runs automatically) checks the rules. Two trips overlap when the new trip starts before the old one ends AND the old trip starts before the new one ends.
If any check fails, the trigger stops the save and sends back an error message, so the bad trip is never stored. Because the rule lives inside the database, it works no matter where the data comes from (the website, a script, or typed-in SQL).

8.       Driver duty rules. Enforce the maximum working hours per day and the minimum rest between shifts, and list any violations.

What it is: These are safety rules for drivers: a maximum number of working hours per day, and a minimum rest time between shifts. The system enforces them automatically and lists any cases where they have been broken. In the proposal's example, a driver who finished at 11 PM cannot be given a 6 AM trip.

Purpose: The proposal says these rules are currently checked from memory, which is unsafe for drivers and passengers. This feature lets the system check them every time instead. It also lets management change the rule values easily when company policy changes.

How it might look in the website: There would be a settings form where an admin can type the maximum hours and the minimum rest. A list of drivers would show each driver's hours for the day. A "violations" table would list any driver and day where a rule was broken.

How it works:

The rule values are stored as rows in the settings table (for example max_hours_per_day = 8, min_rest_hours = 10). Changing a rule just means updating a value, with no code change.

When a trip is saved, the same trigger used in F7 adds up the driver's hours for that day, and finds when their previous shift ended. If the new trip would go over the maximum hours, or start before the minimum rest has passed, it is refused.

The violations report groups trips by driver and by day, using GROUP BY, and compares each day with the day before. This catches older data, or cases where the rules were made stricter after the trips were planned

9.       Daily overview. Show today's trips completed, delayed and cancelled, which buses are out of service, and which drivers are on duty

What it is: This is a single dashboard page that summarises today. It shows how many trips were completed, delayed or cancelled, which buses are out of service, and which drivers are working. It only displays information and never changes anything.

Purpose: A manager should not have to open many reports to understand how today is going. This page puts the most important numbers in one place. It is usually the first page staff see after logging in.

How it might look in the website: There would be summary boxes at the top, for example "Completed 468", "Delayed 46", "Cancelled 2". Below that there could be a chart of trips by hour, a list of buses in maintenance, and a table of drivers on duty. Everything would be for today's date only.

How it works:

The page runs SELECT queries on the trip table for today's date, and counts the trips by their status (completed, cancelled, scheduled).

A completed trip counts as "delayed" if any of its stops in stop_arrival was later than the late limit. Buses out of service come from the bus table where the status is not "active".

Drivers on duty are the drivers who have at least one trip today. Because the page only reads data (it uses SELECT only, never INSERT or UPDATE), it is called a read-only view.

