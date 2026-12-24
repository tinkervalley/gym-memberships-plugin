"use strict";

const typeSelect = document.querySelector("[data-gym-type]");
const audienceRows = Array.from(document.querySelectorAll("[data-audience]"));

if (typeSelect) {
	const updateAudiences = () => {
		const allowed = (typeSelect.selectedOptions[0]?.dataset.audiences || "").split(",");
		let visible = 0;

		for (const row of audienceRows) {
			row.hidden = row.disabled = !allowed.includes(row.dataset.audience);
			if (!row.hidden) visible++;
		}

		document.querySelector("[data-gym-no-audiences]").hidden = visible > 0;
	};

	typeSelect.addEventListener("change", updateAudiences);
	updateAudiences();
}

const featureRoot = document.querySelector("[data-gym-features]");
if (featureRoot) {
	const rows = featureRoot.querySelector("[data-gym-feature-rows]");
	const template = featureRoot.querySelector("[data-gym-feature-template]");

	featureRoot.querySelector("[data-gym-add]").addEventListener("click", () => {
		const row = template.content.firstElementChild.cloneNode(true);
		const index = String(Date.now());
		for (const field of row.querySelectorAll("[name]")) {
			field.name = field.name.replace("__i__", index);
		}
		rows.append(row);
		row.querySelector("input").focus();
	});

	featureRoot.addEventListener("click", (event) => {
		const remove = event.target.closest("[data-gym-remove]");
		if (remove && featureRoot.contains(remove)) {
			remove.closest("[data-gym-feature]").remove();
		}
	});
}

for (const picker of document.querySelectorAll(".gym-picker")) {
	const postId = picker.querySelector("[data-post-id]");
	const postLabel = picker.querySelector("[data-post-label]");
	const clear = picker.querySelector("[data-clear]");
	const disclosure = picker.querySelector("details");
	const input = picker.querySelector("[data-search]");
	const status = picker.querySelector("[data-status]");
	const results = picker.querySelector("[data-results]");
	const find = picker.querySelector("[data-find]");
	const more = picker.querySelector("[data-more]");
	let term = "";
	let page = 1;

	const selectPost = (id, label) => {
		postId.value = id;
		postLabel.textContent = label;
		clear.hidden = !id;
	};

	clear.addEventListener("click", () => {
		selectPost("", "No post selected");
		disclosure.querySelector("summary").focus();
	});

	async function search(nextPage) {
		find.disabled = more.disabled = true;
		status.textContent = "Searching…";
		try {
			const response = await fetch(gymAdmin.url, {
				method: "POST",
				body: new URLSearchParams({
					action: "gym_find_posts",
					nonce: gymAdmin.nonce,
					search: term,
					page: String(nextPage),
				}),
			});
			const result = await response.json();
			if (!response.ok || !result.success) throw new Error("Search failed");

			if (nextPage === 1) results.replaceChildren();
			page = nextPage;
			status.textContent = result.data.posts.length ? "" : "No matching posts on this page.";
			more.hidden = !result.data.more;

			for (const post of result.data.posts) {
				const row = document.createElement("li");
				const button = document.createElement("button");
				const label = post.title + " (#" + post.id + ")";
				button.type = "button";
				button.className = "button-link";
				button.textContent = label + " · " + post.type;
				button.addEventListener("click", () => {
					selectPost(post.id, label);
					disclosure.open = false;
					disclosure.querySelector("summary").focus();
				});
				row.append(button);
				results.append(row);
			}
		} catch {
			status.textContent = "Couldn’t load posts. Try searching again.";
		} finally {
			find.disabled = more.disabled = false;
		}
	}

	find.addEventListener("click", () => {
		term = input.value.trim();
		search(1);
	});
	more.addEventListener("click", () => search(page + 1));
	input.addEventListener("keydown", (event) => {
		if (event.key === "Enter") {
			event.preventDefault();
			find.click();
		}
	});
}
