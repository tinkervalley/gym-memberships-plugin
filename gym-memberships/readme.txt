=== Gym Memberships ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.3.1

Manage membership types, features, offers, and audience pricing. Link each offer to an existing post and query that post in Bricks.

== Setup ==

1. Upload and activate the ZIP in WordPress.
2. In Memberships > Audiences add the filters you need, such as Adult, Student,
   Senior, Active Member, and Non-member.
3. In Memberships > Membership Types add Gym, Studio, and Passes. The name
   and description are the term name and description. Add a feature for each
   included item, with its own title and description. Set Order, such as
   10, 20, and 30. Choose which audience filters apply to each type. Leave
   the list empty for types with general pricing.
4. Add a Membership and choose its type. The native title and editor supply
   the title and description. Membership Details holds Eyebrow, Badge Text,
   Button Text, Price, Order, and Linked Post. A price is display text such
   as "$65 / 4 weeks". Lower order numbers appear first within the type.
5. Select every applicable audience. Use price and linked-post overrides for
   that audience when needed. For example, one Studio Unlimited entry can
   have separate Active Member and Non-member rates and linked posts.

Each audience filter selects one term. If an offer needs a distinct combined
rate, such as Senior Active Member, create that audience as a filter option.
Eligibility and checkout are validated by your checkout provider.

== Bricks ==

Use a Terms query loop for the Membership Types taxonomy (gym_type). Use
{term_name} and {term_description}. The plugin orders that loop by the Order
field. Negative and zero order values are supported.

Inside that loop, add a Posts query loop for Memberships (gym_membership).
Filter it by the Membership Types taxonomy and set the term to {term_id}, so
the nested query uses the current type. Memberships are ordered by their
Order field. Use {post_title} and {post_content}, plus these Gym Memberships
dynamic data tags.
Every tag is listed in the builder under the Gym Memberships group:

* {gym_eyebrow}
* {gym_badge}
* {gym_button_text}
* {gym_price}
* {gym_linked_post_id}

{gym_price} and {gym_linked_post_id} use the selected audience override when
one is set. To show fields from the linked post, add a nested Posts query in
Bricks and include {gym_linked_post_id}. This plugin stores that ID only.

Inside the Membership Types term loop, add a Query Loop and set its query type to
Membership type features. That query reads the features saved on the surrounding
membership type. Inside that loop use:

* {gym_feature_title}
* {gym_feature_description}

These two tags are also in the Gym Memberships picker. They render the
current feature row and are empty outside that query.

For a grouped page, add a Bricks Shortcode element above the outer loop with
[gym_audience_filter]. The filter reloads the page with a shareable query
parameter. It filters types configured for the selected audience and uses
the matching price and linked-post ID. Types without that filter
continue to show their regular offers. Optional [gym_audience_filter type="123"]
limits the choices to that type. The value can be a type slug, such as gym,
or a term ID.

For a standalone Posts loop, Bricks' native Filter - Select, Filter - Radio,
and Filter - Checkbox can use the Audiences taxonomy (gym_audience) or the
Membership Types taxonomy (gym_type). These filters narrow the query results.
Use the provided shortcode for the grouped page and audience-specific rate
switching. Bricks' native AJAX filters have limitations on nested query targets.

For custom integrations, gym_offer_query_args( $type_term_id ) returns a
complete WP_Query argument array for one membership type. Pass the Membership
Type term ID.

The plugin stores content and post IDs. It does not create checkout sessions.
