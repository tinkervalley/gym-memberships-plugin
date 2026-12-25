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
					nonce: gymAdmin.search,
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

const board = document.querySelector("[data-gym-board]");
if (board && window.gymAdmin) {
	const status = board.querySelector("[data-board-status]");
	const lists = { type: "[data-types]", audience: "[data-audiences]", plan: "[data-plans]" };
	let saving = false;
	let saveAgain = false;

	board.addEventListener("pointerdown", (event) => {
		const handle = event.target.closest("[data-handle]");
		const item = handle ? handle.closest("[data-drag]") : null;
		for (const row of board.querySelectorAll("[data-drag]")) row.draggable = false;
		if (item) item.draggable = true;
	});

	board.addEventListener("click", (event) => {
		const toggle = event.target.closest("[data-toggle]");
		if (toggle && board.contains(toggle)) {
			const branch = toggle.closest("[data-role='type'], [data-role='audience']");
			const level = branch && branch.querySelector(":scope > .gym-level");
			if (level) {
				const open = toggle.getAttribute("aria-expanded") !== "true";
				toggle.setAttribute("aria-expanded", open ? "true" : "false");
				level.hidden = !open;
				const label = toggle.querySelector(".screen-reader-text");
				if (label) label.textContent = open ? label.textContent.replace("Show", "Hide") : label.textContent.replace("Hide", "Show");
			}
		}
		const trash = event.target.closest("[data-trash]");
		if (trash && !window.confirm(trash.dataset.trash)) event.preventDefault();
	});

	board.addEventListener("dragstart", (event) => {
		const item = event.target.closest("[data-drag]");
		if (!item) return;
		item.classList.add("is-dragging");
		event.dataTransfer.effectAllowed = "move";
		event.dataTransfer.setData("text/plain", item.dataset.id);
	});

	board.addEventListener("dragover", (event) => {
		const item = board.querySelector(".is-dragging");
		if (!item) return;
		const list = dropList(item, event.target);
		board.querySelectorAll(".is-drop-target").forEach((row) => row.classList.remove("is-drop-target"));
		if (!list || !board.contains(list)) return;
		event.preventDefault();
		const branch = list.closest("[data-role='type'], [data-role='audience']");
		if (branch) branch.classList.add("is-drop-target");
		const level = list.closest(".gym-level");
		if (level && level.hidden) {
			list.append(item);
			return;
		}
		const rows = [...list.querySelectorAll(":scope > [data-drag]")].filter((row) => row !== item);
		const after = rows.find((row) => event.clientY < row.getBoundingClientRect().top + row.offsetHeight / 2);
		list.insertBefore(item, after || null);
	});

	board.addEventListener("dragend", (event) => {
		const item = event.target.closest("[data-drag]");
		if (item) item.classList.remove("is-dragging");
		board.querySelectorAll(".is-drop-target").forEach((row) => row.classList.remove("is-drop-target"));
		for (const row of board.querySelectorAll("[data-drag]")) row.draggable = false;
		const level = item && item.parentElement ? item.parentElement.closest(".gym-level") : null;
		if (level && level.hidden && level.parentElement) openBranch(level.parentElement);
		saveTree();
	});

	function openBranch(branch) {
		const toggle = branch.querySelector(":scope > .gym-row [data-toggle]");
		const level = branch.querySelector(":scope > .gym-level");
		if (!toggle || !level) return;
		toggle.setAttribute("aria-expanded", "true");
		level.hidden = false;
		const label = toggle.querySelector(".screen-reader-text");
		if (label) label.textContent = label.textContent.replace("Show", "Hide");
	}

	function dropList(item, target) {
		if (item.dataset.role === "plan") {
			const audience = target.closest("[data-role='audience']");
			return audience ? audience.querySelector(":scope > .gym-level > [data-plans]") : null;
		}
		if (item.dataset.role === "audience") {
			const type = target.closest("[data-role='type']");
			return type ? type.querySelector(":scope > .gym-level > [data-audiences]") : null;
		}
		return target.closest(lists.type);
	}

	const focused = location.hash ? document.getElementById(location.hash.slice(1)) : null;
	if (focused && board.contains(focused)) {
		const type = focused.closest("[data-role='type']");
		const audience = focused.closest("[data-role='audience']");
		if (type && focused !== type) openBranch(type);
		if (audience && focused.closest("[data-role='plan']")) openBranch(audience);
	}

	function tree() {
		return [...board.querySelectorAll("[data-types] > [data-role='type']")].map((type) => ({
			id: type.dataset.id,
			audiences: [...type.querySelectorAll(":scope > .gym-level > [data-audiences] > [data-role='audience']")].map((audience) => ({
				id: audience.dataset.id,
				plans: [...audience.querySelectorAll(":scope > .gym-level > [data-plans] > [data-role='plan']")].map((plan) => plan.dataset.id),
			})),
		}));
	}

	async function saveTree() {
		if (saving) {
			saveAgain = true;
			return;
		}
		saving = true;
		status.textContent = "Saving order…";
		try {
			const response = await fetch(gymAdmin.url, {
				method: "POST",
				body: new URLSearchParams({
					action: "gym_save_tree",
					nonce: gymAdmin.nonce,
					tree: JSON.stringify(tree()),
				}),
			});
			const result = await response.json();
			if (!response.ok || !result.success) throw new Error("Save failed");
			status.textContent = "Order saved.";
		} catch {
			status.textContent = "Couldn’t save the order. Reload the page and try again.";
		} finally {
			saving = false;
			if (saveAgain) {
				saveAgain = false;
				saveTree();
			}
		}
	}
}
