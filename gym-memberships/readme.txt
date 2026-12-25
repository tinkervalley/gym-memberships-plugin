=== Gym Memberships ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.4.4

Manage membership types, audiences, and plans. Link each plan to an existing post and query that post in Bricks.

== Setup ==

1. Upload and activate the ZIP in WordPress.
2. Open Memberships. Add a type, such as Gym, Studio, or Passes. Edit the type
   for its description and features. Each feature has a title and description.
3. Inside a type, add an audience, such as Adult, Student, or Senior 55+.
4. Inside an audience, add a plan. Edit the plan for its description, Eyebrow,
   Badge Text, Button Text, Price, and Linked Post. A price is display text
   such as "$65 / 4 weeks".
5. The list is a collapsed tree. Open a type to see its audiences, which stay
   collapsed until you open one. Drag the handle to reorder a row, or drop a
   plan on another audience to move it. The same order is used in Bricks.
   On a plan's edit screen, the Audience field moves it as well.

Plans that need a different price for another audience are separate plans.
Eligibility and checkout are validated by your checkout provider.

Content saved by an earlier version is converted on the next load. Each old
membership type becomes a type. Each audience assigned to a plan becomes an
audience under that type. A plan that belonged to more than one audience is
copied under each of those audiences, keeping that audience's price and linked
post. A plan with no audience is placed under an audience named General.

== Bricks ==

Add a Query Loop and set its query type to Gym memberships. On its own, that
query lists the types in the backend order. Use {post_title} and {post_content}.

Nest the same Gym memberships query inside a type. It lists that type's
audiences. Nest it once more inside an audience and it lists that audience's
plans. Do not add a taxonomy filter. The plugin chooses the level from the
loop around it and keeps the backend order.

On a Gym memberships query, Plans chooses which plans to list. Current
audience lists the plans for the audience around that loop. All plans lists
every plan in the surrounding type, still in the Memberships screen order.
Outside a type, All plans lists every plan.

Use these Gym Memberships dynamic data tags on a plan.
Every tag is listed in the builder under the Gym Memberships group:

* {gym_eyebrow}
* {gym_badge}
* {gym_button_text}
* {gym_price}
* {gym_linked_post_id}

Inside a plan loop, add a Query Loop and set its query type to Linked post.
That query returns the post selected on the plan. Use the normal post tags,
such as {post_title}, inside it. The Gym Memberships tags, such as
{gym_button_text} and {gym_price}, still read the plan around that loop.
{gym_linked_post_id} is that post's ID. The plugin does not read any other
field from the linked post.

Inside a type loop, add a Query Loop and set its query type to Membership type
features. That query reads the features saved on the surrounding type. Inside
that loop use:

* {gym_feature_title}
* {gym_feature_description}

These two tags are also in the Gym Memberships picker. They render the
current feature row and are empty outside that query.

The plugin stores content and post IDs. It does not create checkout sessions.
