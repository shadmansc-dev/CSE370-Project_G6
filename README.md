# CSE370-Project
CityRoute
Route, bus and driver management for a city bus company

The idea
CityRoute is a web system for a company that runs city buses. It stores the routes and their stops in order, the buses and drivers, and the trips that run each day. It also records fuel, maintenance, delays and money earned, so the company can see what is working and what is not.
It covers operations only. There is no seat selection and no online ticket booking.
It is used by schedulers, depot managers and the company's management.

The problem
A bus company runs hundreds of trips every day, and the planning is mostly done on paper or in spreadsheets.
•         The same bus or driver can be given two trips that overlap, and nobody notices until the morning.
•         Rules such as maximum working hours and minimum rest for drivers are checked from memory.
•         A bus misses its service because no one counts the kilometres since the last one.
•         Delay and fuel records exist but are never analysed, so late routes and wasteful buses stay hidden.

CityRoute keeps all of it in one database and refuses plans that break the rules.

How it works in practice
A route has 18 stops in order. A passenger travels from stop 3 to stop 11, and the fare is worked out from the distance between those two stops.
A scheduler tries to give a driver a 6 AM trip, but that driver finished work at 11 PM the night before. The system refuses, because the minimum rest has not passed. Another bus is 400 km from its next service, so it appears on the maintenance list before it is scheduled again. Later, the delay report shows that stop 9 is on average 12 minutes late in the evening rush.


How much data
About 30 routes with 20 trips a day each, over six months, gives roughly 100,000 trips. On top of that come arrival records per stop, fuel entries and maintenance logs. We do not have real company data, so we will generate realistic fake data with a script.
What makes it different
•         Clash and rest-rule checks. A bus or a driver cannot be double-booked, and a driver cannot start a shift before the minimum rest has passed.
•         Fares and delays based on stop order. Because stops are stored in order with distances, we can work out the fare between any two stops and find which stops are late.
