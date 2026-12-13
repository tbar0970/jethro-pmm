var TBLib = {
	activeRowSelector: 'tr:not([hidden]):not(.expandable-row-deleted)',
	rowDeletionState: new WeakMap(),
	newRows: new WeakSet(),
};


/***********************************
 * Event handlers
 ************************************/

$(document).ready(function() {

	if ($('.stop-js').length) return; /* Classname flag for big pages that don't want JS to run */

	$('body').on('click', 'a[href^="mailto:"], a[href*="mail.google.com"]', TBLib.handleMailtoClick);
	
	var i = document.createElement('input');
	if (!('autofocus' in i) || $('[autofocus]').length == 0) {
		// native autofocus is not supported, or no element is using it
		if ($('.initial-focus, .autofocus, [autofocus]').length) {
			setTimeout(function() {
				TBLib.applyInitialFocus($('.initial-focus, .autofocus, [autofocus]'));
			}, 200);
		} else if (document.location.hash.length == 0) {
			// Focus the first visible input
			setTimeout(function() {
				TBLib.applyInitialFocus($('body input[type!=checkbox]:visible, select:visible').not('.btn-link, [type=checkbox], [type=radio], [type=submit]').not('.no-autofocus *, .no-autofocus'));
			}, 200);
		}
	}
	$('input[autoselect]').each(function() {
		this.select();
	});

	//// VALIDATION ////
	$('input.bible-ref').change(TBLib.validateBibleRefInput);
	$('input.valid-email').change(TBLib.validateEmailInput);
	$('input.day-box').change(TBLib.validateDayBoxInput);
	$('input.year-box').change(TBLib.validateYearBoxInput);
	$('input.phone-number').change(TBLib.validatePhoneNumberInput);
	$('input[regex]').change(TBLib.validateRegexInput);

	$('textarea[maxlength]').keypress(function() {
		var m = parseInt($(this).attr('maxlength'), 10);
		return ((m < 1) || (this.value.length <= m));
	});
	$('.optional .compulsory').removeClass('compulsory');
	$('form').submit(TBLib.handleFormSubmit);
	$('form.disable-submit-buttons input[type=submit]').click(function() {
		// The submit button itself will be disabled on submit, so we
		// create a hidden element to preserve its value in the request
		var h = '<input type="hidden" name="'+this.name+'" value="'+this.value+'" />';
		$(this).addClass('submit-in-progress').after(h);

	})

	//// POPUPS ETC ////

	$('a.med-popup').click(TBLib.handleMedPopupLinkClick).each(function() {
		if (!this.title) this.title = '(Opens in a new window)';
	});
	$('a.med-newwin').click(TBLib.handleMedNewWinLinkClick).attr('title', '(Opens in a new window)');

	//// CLICKABLE THINGS ETC ////

	// Ability for any element to submit the form it's part of
	$('.submit').click(function() {
		if ($(this).hasClass('confirm-title')) {
			if (!confirm("Are you sure you want to "+this.title[0].toLowerCase()+this.title.substr(1)+"?")) {
				return false;
			}
		}
		if (this.target) {
			var form = $('#'+this.target);
		} else {
			var form = $(this).parents('form');
		}
		if (form.length) {
			if (!form[0].onsubmit || form[0].onsubmit()) $(form[0]).submit();
		}
		return false;
	});

	$('.back').click(function() {
		history.back();
	});

	// Ability to click anywhere on a table row to activate the primary link.
	// If a <a class="rowlink"> exists in the row, it takes priority;
	// otherwise the first <a> in the row is used (backwards-compatible).
	$('table.clickable-rows td').click(function(e) {
		// Clicks landing on a modal-trigger link (Add Note / Send SMS) are
		// handled by delegated handlers in jethro.js. Assigning self.location
		// here would race that handler with a page load, defeating the modal
		// and middle/ctrl-click's open-in-new-tab.
		if ($(e.target).closest('a[data-toggle]').length) return;
		var t = $(this);
		var myLinks = t.find('a, input');
		if (!myLinks.length) {
			var row = $(this).parent('tr');
			var rowLinks = row.find('td>a[href!=#]');
			if (rowLinks.length) {
				var primary = rowLinks.filter('.rowlink');
				self.location = (primary.length ? primary : rowLinks).first()[0].href;
			}
		} else if (myLinks.filter('a').length == 1) {
			self.location = myLinks[0].href;
		}
	});

	$('a.take-parent-click').parent()
		.css('cursor', 'pointer')
		.click(function() {
			self.location.href = $(this).find('a.take-parent-click').attr('href');
		});

	$('table.deletable').each(function() { TBLib.setupDeletableTable(this); });
	// Initialize inner tables first so their row controls are copied with the outer row.
	$('table.expandable').get().reverse().forEach(TBLib.setupExpandableTable);
	// A row that is blank once set up, like one the browser creates, holds nothing to keep until Save.
	$('table.deletable > tbody > tr').each(function() {
		const row = $(this);
		if (!row.children('.expandable-delete-cell').children('input.delete-row[name]').length && TBLib.allInputsEmpty(row)) {
			TBLib.newRows.add(this);
		}
	});
	$(document).on('click focusin', 'table.expandable input, table.expandable select, table.expandable textarea', TBLib.handleTableExpansion);
	$(document).on('input change', 'table.expandable.deletable tr', function(event) {
		if (event.target.closest('tr') === this && !event.target.classList.contains('delete-row')) {
			TBLib.updateDeleteCheckbox($(this));
		}
	});
	$(document).on('change', 'table.deletable input.delete-row', function() {
		const table = this.closest('table');
		TBLib.toggleRowDeletion.call(this);
		// Page scripts that read the rows (e.g. roster clash detection) recompute on this event.
		table.dispatchEvent(new Event('expandable-rowschange', { bubbles: true }));
	});
	$(document).on('click', 'table.deletable tr.expandable-row-deleted', function(event) {
		if (event.target.closest('input.delete-row')) return;
		const checkbox = this.querySelector(':scope > .expandable-delete-cell > input.delete-row');
		if (checkbox.disabled) return; // A marked parent row has disabled this nested row.
		event.stopPropagation();
		checkbox.click();
	});

	// Ability to enable/disable the children of a related element
	// using data-toggle="enable" and data-target="selector of what to enable/disable"
	$('[data-toggle=enable], [data-toggle=disable]').change(function() {
		var newDisabledVal = ($(this).attr('data-toggle') == 'disable') ? this.checked : !this.checked;
		if (this.type == 'radio') {
			$('input[name='+this.name+']').each(function() {
				if ($(this).attr('data-target')) {
					newDisabledVal = $(this).attr('data-toggle') == 'disable' ? this.checked : !this.checked;
					$($(this).attr('data-target')).attr('disabled', newDisabledVal);
				}
			});
		} else if (this.type == 'checkbox') {
			$($(this).attr('data-target')).attr('disabled', newDisabledVal);
		} else {
			var newDisabledVal = ($(this).attr('data-toggle') == 'disable') ? this.value : !this.value;
			// eg select box
			$($(this).attr('data-target')).attr('disabled', newDisabledVal);
		}

	}).change();

	/**
	 * <select data-toggle="visible" data-target="row .option" data-match-attr="data-mytype"> ...
	 * <div class="option" data-mytype="x"></div>
	 * <div class="option" data-mytype="y"></div>
	 */
	// needs to attach to document so that dynamically-generated buttons can work
	$( document ).on('change', 'input[data-toggle=visible][type!=checkbox], select[data-toggle=visible]', function(event) {
		var base = $(document);
		var targetExp = $(this).attr('data-target');
		if (/^row /.test(targetExp)) {
			base = $(this).parents('tr:first');
			targetExp = targetExp.substr(4);
		}
		target = base.find(targetExp);
		target.hide();
		var attrName = $(this).attr('data-match-attr');
		var targetValue = this.value;
		target.each(function() {
			if (-1 != $.inArray(targetValue, $(this).attr(attrName).split(' '))) {
				$(this).show();
			}
		})
	})
	$('input[data-toggle=visible][type!=checkbox][type!=radio], select[data-toggle=visible]').change();

	// needs to attach to document so that dynamically-generated buttons can work
	$( document ).on('click', '[data-toggle=visible]', function(event) {
		if ($(this).is('input[type!=checkbox], select')) return;

		var targetExp = $(this).attr('data-target');
		var target = null;
		if (targetExp == 'next') {
			target = $(this).next();
		} else {
			var base;
			if (/^row /.test(targetExp)) {
				base = $(this).parents('tr:first');
				targetExp = targetExp.substr(4);
			} else {
				base = $(document.body);
			}
			target = base.find(targetExp);
		}
		target.toggle();
		event.stopPropagation();
	});


	// Ability to change the form action when a button is clicked.  Allows one form to submit to several different places.
	$('input[data-set-form-action], button[data-set-form-action]').click(function() {
		this.form.action = $(this).attr('data-set-form-action');
	});

	// Ability to have input fields that become compulsory only when certain submit buttons are clicked
	$('input[data-require-fields]').click(function() {
		var ok = true;

		// data-require-fields attribute identifies the required form element with a jquery selector, e.g. '#add_existing_group [name=groupid]'
		// Evaluate the value of data-require-fields to get the required form element.
		$($(this).attr('data-require-fields')).each(function() {
			if (!this.value) {
				TBLib.markErroredInput(this, 'This field is required');
				ok = false;
				return;
			}
		})
		return ok;
	})

	var selectChooserRadios = $('input.select-chooser-radio');
	if (selectChooserRadios.length) {
		selectChooserRadios.change(function() {
			$('input[name='+this.name+']').each(function() {
				$('select[name='+this.value+']').attr('disabled', !this.checked);
				$('select[name='+this.value+'[]]').attr('disabled', !this.checked);
			});
		});
		$(selectChooserRadios.get(0)).change();
	}


	/**
	 * Radio list - Enables and disables inputs according to a set of radio buttons.  Eg.
	 * <span class="radio-list"><input type="radio" name="xyz" value="fixed" /><input type="text" name="fixedvalue" /></span><br />
	 * <span class="radio-list"><input type="radio" name="xyz" value="relative" /><input type="text" name="relativevalue" /></span>
	 * will disable the relativevalue box when you click the "fixed" radio button, and vice versa.
	 */
	$('.radio-list input[type!=radio]').each(function() {
		$(this).focus(function() {
			$(this).parents('span.radio-list').find('input[type=radio]').attr('checked', true);
		});
	});

	// Buttons to modify rows in a table
	$('.move-row-up').click(function() {
		var row = $(this).closest('tr');
		var previous = row.prevAll(TBLib.activeRowSelector).first();
		previous.before(row);
	});
	$('.move-row-down').click(function() {
		var row = $(this).closest('tr');
		var next = row.nextAll(TBLib.activeRowSelector).first();
		next.after(row);
	});
	$('.insert-row-below').click(function() {
		TBLib.expandTable(this.closest('table'), this.closest('tr'));
	});

	// Add a confirmation based on the title of the clicked element
	$('.confirm-title').click(function(event) {
		if (!$(this).hasClass('submit')) {
			if (!confirm("Are you sure you want to "+this.title[0].toLowerCase()+this.title.substr(1)+"?")) {
				event.preventDefault();
				event.stopImmediatePropagation();
				return false
			}
		}
	});

	$('[data-confirm]').click(function(event) {
		if (!confirm($(this).attr('data-confirm'))) {
			event.preventDefault();
			event.stopImmediatePropagation();
			return false
		}
	});

	$('.double-confirm-title').click(function(event) {
		if (!( confirm("Are you sure you want to "+this.title[0].toLowerCase()+this.title.substr(1)+"?")
				&& confirm("This action cannot be undone.  Are you sure?"))) {
			event.preventDefault();
			event.stopImmediatePropagation();
			return false;
		}
	});


	// A checkbox that selects all the other checkboxes in the same table column
	$('input.select-all').click(TBLib.handleSelectAllClick);

	// Control a hidden input using a checkbox (since the checkbox won't get submitted if unchecked)
	$('.toggle-next-hidden').each(function() {
		var hidden = $(this).next('input[type="hidden"]').get(0);
		if (hidden == null) {
			alert('TBLIB ERROR: Could not find next hidden input');
		} else {
			this.checked = (hidden.value == 1);
		}
	});
	$(document).on('change', '.toggle-next-hidden', function() {
		var hidden = $(this).next('input[type="hidden"]').get(0);
		hidden.value = this.checked ? "1" : "0";
	});

	// A set of checkboxes that check/uncheck each other based on bitmask relationships between their values
	$('.bitmask-boxes input[type=checkbox]').click(TBLib.handleBitmaskBoxClick);

	// Change the classname and title of a select box based on the classname and title of the selected option
	// Used in rostering
	$('.bubble-option-props select').bind('change', function(e) {
		this.className = this.options[this.selectedIndex].className;
		this.title = this.options[this.selectedIndex].title;
	}).bind('keypress', function(e) {
		this.className = this.options[this.selectedIndex].className;
		this.title = this.options[this.selectedIndex].title;
	}).change();

	// When a textbox is focused, select just the basename of a filename value (eg excluding the .txt in somefile.txt)
	$('input.select-basename').focus(TBLib.selectBasename);



	setTimeout('setupUnsavedWarnings()', 400);

	/** used to show/hide service notes */
	$('.toggle-next-tr').click(function() {
		$(this).parents('tr:first').next('tr').toggle();
		if ($(this).hasClass('icon-chevron-down')) {
			$(this).removeClass('icon-chevron-down').addClass('icon-chevron-up');
		} else if ($(this).hasClass('icon-chevron-up')) {
			$(this).removeClass('icon-chevron-up').addClass('icon-chevron-down');
		}
	});

	$('.accordion-heading a').click(function() {
		// Adjust the chevrons on click
		var subs;
		if ((subs = $(this).find('.icon-chevron-up')).length) {
			// collapsing this one
			subs.removeClass('icon-chevron-up').addClass('icon-chevron-down');
		} else if ((subs = $(this).find('.icon-chevron-down')).length) {
			// expanding this one
			$(this).parents('.accordion').find('.accordion-heading .icon-chevron-up').removeClass('icon-chevron-up').addClass('icon-chevron-down');
			subs.removeClass('icon-chevron-down').addClass('icon-chevron-up');
		}
	});

	$('a[data-method=post]').each(function() {
		var p = $(this).attr('href').split('?');
		var action = p[0];
		var params = p[1].split('&');
		var pform = $(document.createElement('form'));
		$('body').append(pform);
		pform.attr('action', action);
		pform.attr('method', 'post');
		pform.css('display', 'none');
		for (var i = 0; i < params.length; i++) {
			var tmp = ("" + params[i]).split('=');
			var key = tmp[0], value = tmp[1];
			pform.append('<input type="hidden" name="' + key + '" value="' + value + '" />');
		}
		if (!window.postFormID) window.postFormID = 0;
		pform.attr('id', 'postform'+(window.postFormID++));
		$(document.body).append(pform);
		this.href="javascript:document.getElementById('"+pform.attr('id')+"').submit()";
	});

	// This is used only by the component library page.
	// That page could be reworked and this feature removed
	TBLib.anchorBottom('.anchor-bottom');

	$('a[target="_append"]').click(function() {
		 $.get(this.href, function(data) {
            $('#body').append(data);
        });
		return false;
	});
	
	$("[data-action=copy-tsv]").click(function() {
		var link = this;
		var oldLabel = this.innerHTML;
		TBLib.copyTSV($(this).parents('table:first').get(0)).then(function() {
			link.innerHTML = '✔ Copied';
			setTimeout(function() {
				link.innerHTML = oldLabel;
			}, 2000);
		});
	});
	$("[data-action=copy-table]").click(function() {
		var link = this;
		var oldLabel = this.innerHTML;
		TBLib.copyTable($(this).parents('table:first').get(0)).then(function() {
			link.innerHTML = '✔ Copied';
			setTimeout(function() {
				link.innerHTML = oldLabel;
			}, 2000);
		});
	});

	// Need to apply on document level so that the handler runs on buttons added after pageload
	$( document ).on('click', '[data-action=copy]', function(event) {
		var target = $($(this).attr('data-target'));
		var t = '';
		if (target.is('input, textarea')) {
			t = target.val();
			target.get(0).select();
		} else {
			t = target.get(0).innerText || target.text();
		}

		if (!window.isSecureContext) {
			alert("Clipboard access requires HTTPS");
			return false;
		}

		navigator.clipboard.writeText(t).then(function() {
			var el = this;
			var oldLabel = el.value || el.innerHTML;
			if ($(el).is('input')) {
				el.value = '✔ Copied';
				setTimeout(function() { el.value = oldLabel; }, 2000);
			} else {
				el.innerHTML = '✔ Copied';
				setTimeout(function() { el.innerHTML = oldLabel; }, 2000);
			}
		}.bind(this)).catch(function() {
			alert("Clipboard access was denied — check your browser permissions");
		});

		return false;
	});

	$('input[type=file][max-bytes').change(function() {
		if (this.files[0].size > $(this).attr('max-bytes')) {
			alert("Sorry, that file is too big - please choose a smaller one");
			this.value = "";
		}
	});

	$('input[type=email]').on('paste', function(event) {
		var text = event.originalEvent.clipboardData.getData('text/plain');
		if (text.indexOf('mailto:') == 0) {
			this.value = text.substr(7); // chop off 'mailto';
			event.preventDefault();
			return false;
		}
	})

	highlightControlGroupFromUrlParams();
});

/**
 * Focus the first element of jqElts, unless focus has already moved elsewhere.
 *
 * Called from a 200ms timer in $(document).ready (above).  That delay is long
 * enough for a fast typist -- or a browser-automation script -- to have focused
 * a field of their own first, and yanking focus back then sends the rest of
 * their keystrokes into the wrong input.  So we only place the initial focus
 * while nothing else holds it.
 *
 * Reproducing the bug this guards against (it hit the Playwright setup-wizard
 * test, tests/functional/walkthrough/walkthrough.spec.ts):
 *
 *   1. Open a page whose first visible input is not the one you want to type
 *      into -- e.g. the installer on an empty database: System Name is the
 *      first field, the Congregations table the last.
 *   2. Less than 200ms after DOMContentLoaded, focus one of the later fields
 *      and type into it.  Playwright's fill() hits the window reliably: it
 *      focuses + selects the target in one round trip, then delivers the text
 *      as keystrokes (CDP Input.insertText) in the next one.
 *   3. Unguarded, the timer fires between those two round trips and focuses
 *      System Name, so the text lands there instead: "St DemosVille" + "6pm"
 *      = "St DemosVille6pm", while the congregation row stays empty.  The
 *      Congregations table then stops growing too, because rows are appended
 *      on focus (TBLib.handleTableExpansion) only when the row above is
 *      non-empty.
 *
 * While nothing is focused the browser reports document.activeElement as
 * <body> (or <html>, or null in a detached document), so that is what we treat
 * as "the initial focus is still ours to place".
 */
TBLib.applyInitialFocus = function(jqElts)
{
	var active = document.activeElement;
	if (active && (active !== document.body) && (active !== document.documentElement)) return;
	var elt = jqElts.get(0);
	if (elt) elt.focus();
}

/**
 * Highlight a particular edit-mode form element ('.control-group'), with a text callout saying what needs to happen. 'hl' URL param identifies the form element, and 'hltext' supplies the help text.
 */
function highlightControlGroupFromUrlParams() {
	const params = new URLSearchParams(window.location.search);
	const cgSelector = params.get('hl');        // Control group field ID (id, not selector).
	const helpText = params.get('hltext');    // text to display
	if (!cgSelector || !helpText) return; // nothing to do
	highlightControlGroup(cgSelector, helpText);
}

function highlightControlGroup(cgId, helpText) {
	try {
		const $target =  $(`.control-group#field-${cgId}`);
		if ($target.length == 0) return;

		// Float our control group left and our help text right
		$target.addClass('pull-left');

		let firstChild = $target.find(".controls").children(":first-child");
		// Focus the input element, disabling autofocus if present
		firstChild.focus();
		$('.autofocus').removeClass('autofocus');
		$('<span class="floating-box pull-right"></span>')
			.text(helpText)
			.insertBefore(firstChild);
		// If help text was floating to the right, move it to below (change help-inline to help-block), to make way for our help text.
		$target.find('.help-inline').each(function() {
			$(this).removeClass('help-inline').addClass('help-block');
		});
		// Clear float so later elements don't float right
		$target.after("<div style=\"clear: both;\"></div>");

		// Scroll to element
		$('html, body').animate({
			scrollTop: $target.first().offset().top - 200
		}, 300);
	} catch (e) {
		console.error('Invalid selector in hl parameter:', cgId);
	}
}

window.DATA_CHANGED = false;
function setupUnsavedWarnings()
{
	var warnForms = $('form.warn-unsaved');
	if (warnForms.length) {
		warnForms.submit(function() {
			window.DATA_CHANGED = false;
		}).find('input, select, textarea').keypress(function() {
			window.DATA_CHANGED = true;
		}).change(function() {
			window.DATA_CHANGED = true;
		})
		window.onbeforeunload = function() {
			if (window.DATA_CHANGED) return 'You have unsaved changes which will be lost if you don\'t save first';
		}
	}
}

TBLib.selectBasename = function() {
	var end = this.value.lastIndexOf('.');
	if ("selectionStart" in this) {
		this.setSelectionRange(0, end);
	} else if ("createTextRange" in this) {
		var t = this.createTextRange();
		//end -= start + o.value.slice(start + 1, end).split("\n").length - 1;
		//start -= o.value.slice(0, start).split("\n").length - 1;
		t.move("character", 0), t.moveEnd("character", end), t.select();
	}
}

TBLib.validateRegexInput = function()
{
	const value = this.value.trim();
	let valid = true;

	if (value === '') {
		// empty input is valid
	} else {
		if (r = $(this).attr('regex')) {
			var ro = new RegExp(r, 'i');
			if (!ro.test(this.value)) {
				TBLib.markErroredInput(this, 'Invalid value - does not match the required pattern');
				return false;
			}
		}
	}
	if (valid) {
		TBLib.clearErroredInput(this);
	}
	return valid;
}

TBLib.validateBibleRefInput = function()
{
	const value = this.value.trim();
	let valid = true;

	if (value === '') {
		// empty input is valid
	} else {
		var re=/^(genesis|gen|genes|exodus|exod|ex|leviticus|levit|lev|numbers|nums|num|deuteronomy|deut|joshua|josh|judges|judg|ruth|1samuel|1sam|2samuel|2sam|1kings|1ki|2kings|2ki|1chronicles|1chron|1chr|2chronicles|2chron|2chr|ezra|nehemiah|nehem|neh|esther|esth|est|job|psalms|psalm|pss|ps|proverbs|prov|pr|ecclesiastes|eccles|eccl|ecc|song|sng|sg|songsol|songofsolomon|songofsongs|songofsong|sos|songofsol|isaiah|isa|jeremiah|jerem|jer|lamentations|lam|ezekiel|ezek|daniel|dan|hosea|hos|joel|jl|jo|amos|am|obadiah|obad|obd|ob|jonah|jon|micah|mic|nahum|nah|habakkuk|hab|zephaniah|zeph|haggai|hag|zechariah|zech|zec|malachi|mal|matthew|mathew|matt|mat|mark|mk|luke|lk|john|jn|actsoftheapostles|acts|ac|romans|rom|1corinthians|1cor|2corinthians|2cor|galatians|gal|ephesians|eph|philippians|phil|colossians|col|1thessalonians|1thess|1thes|2thessalonians|2thess|2thes|1timothy|1tim|2timothy|2tim|titus|tit|ti|philemon|hebrews|heb|james|jam|1peter|1pet|2peter|2pet|1john|1jn|2john|2jn|3john|3jn|jude|revelation|rev)(([0-9]+)([\-\:.]))?(([0-9]+)([\-\:.]))?(([0-9]+)([\-\:.]))?([0-9]+)(,[0-9]+(-[0-9]+)?)?$/gi;

		if (!this.value.replace(/ /g, '').match(re)) {
			TBLib.markErroredInput(this, 'Invalid bible reference - ' + this.value.replace(/ /g, ''));
			valid = false;
		}
	}
	if (valid) {
		TBLib.clearErroredInput(this);
	}
	return valid;
}

TBLib.validateDayBoxInput = function () {
	const value = this.value.trim();
	let valid = true;

	if (value === '') {
		// empty input is valid
	} else {
		const intVal = parseInt(value, 10);
		if (isNaN(intVal) || intVal < 1 || intVal > 31) {
			TBLib.markErroredInput(this, 'Day of month must be between 1 and 31');
			valid = false;
		}
	}
	if (valid) {
		TBLib.clearErroredInput(this);
	}
	return valid;
};

TBLib.validateYearBoxInput = function()
{
	const value = this.value.trim();
	let valid = true;

	if (value === '') {
		// empty input is valid
	} else {
		const intVal = parseInt(value, 10);
		if (isNaN(intVal) || (intVal < 1900) || (intVal > 3000)) {
			TBLib.markErroredInput(this, 'Year must be between 1900 and 3000');
			valid = false;
		}
	}
	if (valid) {
		TBLib.clearErroredInput(this);
	}
	return valid;
}

TBLib.validateEmailInput = function()
{
	const value = this.value.trim();
	let valid = true;

	if (value === '') {
		// empty input is valid
	} else {
		var rx = /^[^@]+@\w+([\.-]\w+)+$/;
		if (!this.value.match(rx)) {
			TBLib.markErroredInput(this, 'This field must contain a valid email address, or be blank');
			valid = false;
		}
	}
	if (valid) {
		TBLib.clearErroredInput(this);
	}
	return valid;
}

TBLib.validatePhoneNumberInput = function()
{
	const value = this.value.trim();
	let valid = true;

	if (value === '') {
		// empty input is valid
	} else {
		if (value.match(/[A-Za-z]/)) {
			TBLib.markErroredInput(this, 'Phone numbers cannot contain letters');
			valid = false;
			return false;
		}
		const numVal = value.replace(/[^0-9]/g, '');
		var validLengths = $(this).attr('validlengths').split(',');
		var lengthOK = false;
		var digitOptions = '';
		for (var j=0; j < validLengths.length; j++) {
			if (numVal.length == validLengths[j]) lengthOK = true;
			if (j == 0) {
				digitOptions = validLengths[0];
			} else if (j < (validLengths.length - 1)) {
				digitOptions += ', '+validLengths[j];
			} else {
				digitOptions += ' or '+validLengths[j];
			}
		}
		if (!lengthOK) {
			TBLib.markErroredInput(this, 'This phone number must have '+digitOptions+' digits');
			valid = false;
		}
	}
	if (valid) {
		TBLib.clearErroredInput(this);
	}
	return valid;
}


TBLib.medLinkPopupWindow = null;
TBLib.handleMedPopupLinkClick = function(elt)
{
	if (!elt.href) elt = this;
	var myWidth = Math.max(500, Math.min(700, (window.innerWidth/2)));
	var myHeight = Math.max(500, (window.innerHeight * 0.8));
	TBLib.medLinkPopupWindow = window.open(elt.href, elt.target ? elt.target : 'medpopup', 'height='+myHeight+',width='+myWidth+',top=15,resizable=yes,scrollbars=yes');
	if (TBLib.medLinkPopupWindow) {
		TBLib.medLinkPopupWindow.focus();
	} else {
		alert('Jethro tried but could not open a popup window - you probably have a popup blocker enabled.  Please disable the popup blocker for this site, reload the page and try again.');
	}
	return false;
}

TBLib.medLinkNewWindow = null;
TBLib.handleMedNewWinLinkClick = function()
{
	TBLib.medLinkNewWindow = window.open(this.href, this.target ? this.target : 'medpopup', 'height=480,width=750,resizable=yes,scrollbars=yes,toolbar=yes,menubar=yes');
	if (TBLib.medLinkNewWindow) {
		TBLib.medLinkNewWindow.focus();
	} else {
		alert('Jethro tried but could not open a popup window - you probably have a popup blocker enabled.  Please disable your popup blocker for this site, reload the page and try again.');
	}
	return false;
}


TBLib.setupExpandableTable = function(table)
{
	if (table.dataset.expandOnChange) {
		TBLib.setupExpandableSelection(table);
		return;
	}
	var rows = $(table).find('tbody:first > tr');
	if (!rows.length) return;

	$(table).data('expandable-next-index', rows.length);
	rows.each(function(index) { $(this).data('expandable-index', index); });

	TBLib.expandTable(table);
	$(table).find('.compulsory').removeClass('compulsory');
}

/** @see docs/docs/developer/reference/action-plan-group-rows.md */
TBLib.setupExpandableSelection = function(table)
{
	const selector = table.dataset.expandOnChange;
	const body = table.tBodies[0];
	const blankRow = body.lastElementChild.cloneNode(true);
	// Inline data scripts in the source row have already run.
	blankRow.querySelectorAll('script').forEach(script => script.remove());
	const blankValue = blankRow.querySelector(selector)?.value;
	const isBlank = control => !control?.value || control.value === blankValue;
	$(table).data('expandable-selection', { blankRow, selector, isBlank });
	$(body.rows).each(function() { TBLib.updateDeleteCheckbox($(this)); });
	$(table).on('change', selector, function() {
		if (this.closest('tr') === $(body).children(TBLib.activeRowSelector).last()[0] && !isBlank(this)) {
			TBLib.expandTable(table);
		}
	});
}

/** @see docs/docs/developer/reference/expandable-forms.md */
TBLib.setupDeletableTable = function(table)
{
	$(table).find('tbody:first > tr').each(function() {
		var row = $(this);
		var cell = row.children('.expandable-delete-cell');
		if (!cell.length) cell = $('<td class="expandable-delete-cell"></td>').appendTo(row);
		cell.children('input[type=checkbox]').addClass('delete-row').attr('aria-label', 'Delete row');
		TBLib.updateDeleteCheckbox(row);
	});
}

/**
 * In a keyed deletable table the × removes a row, so a key select with a value hides its blank
 * option rather than offering a second way to blank the row.
 * @see docs/docs/developer/reference/expandable-forms.md
 */
TBLib.updateBlankChoices = function(row)
{
	const table = row.closest('table');
	const key = table.attr('data-expandable-key');
	if (!key || !table.is('.expandable.deletable')) return;
	row.find(key).filter('select').each(function() {
		const blank = [...this.options].find(option => option.value === '');
		if (blank) blank.hidden = blank.disabled = this.value !== '';
	});
}

TBLib.updateDeleteCheckbox = function(row)
{
	TBLib.updateBlankChoices(row);
	const cell = row.children('.expandable-delete-cell');
	if (!cell.length || row.hasClass('expandable-row-deleted')) return;
	const checkbox = cell.children('input.delete-row');
	const protectedRow = cell.is('[data-expandable-delete-protected]');
	// A saved record with a named delete flag is not a blank entry.
	if (!protectedRow && !checkbox.attr('name') && row.closest('table').hasClass('expandable')
			&& TBLib.allInputsEmpty(row)) {
		if (checkbox[0] === document.activeElement) {
			row[0].tabIndex = -1;
			row[0].focus();
		}
		checkbox.remove();
	} else if (!checkbox.length) {
		const remove = $('<input type="checkbox" class="delete-row" aria-label="Delete row" title="Delete row">');
		if (protectedRow) {
			remove.prop('disabled', true).attr('title', 'This row cannot be deleted');
		}
		cell.append(remove);
	}
}

TBLib.toggleRowDeletion = function()
{
	const row = this.closest('tr');
	const table = row.closest('table');
	const expandable = table.classList.contains('expandable');
	const jqRow = $(row);
	const next = jqRow.nextAll(TBLib.activeRowSelector).first();
	const previous = jqRow.prevAll(TBLib.activeRowSelector).first();

	if (this.checked) {
		// Make the replacement while the last row is still available to clone.
		if (expandable && !next.length && (!previous.length || !TBLib.allInputsEmpty(previous))) {
			TBLib.expandTable(table);
		}
		if (TBLib.newRows.has(row)) {
			TBLib.removeNewRow(row);
			return;
		}
		const controls = [...row.querySelectorAll('input:enabled, select:enabled, textarea:enabled, button:enabled')]
			.filter(control => control !== this);
		const inactive = [];
		// Keep the cells hit-testable so a click anywhere in the inactive row can undo.
		for (const cell of row.cells) {
			for (const element of cell.children) {
				if (element === this || element.inert) continue;
				element.inert = true;
				inactive.push(element);
			}
		}
		for (const control of controls) control.disabled = true;
		TBLib.rowDeletionState.set(row, { controls, inactive });
		row.classList.add('expandable-row-deleted');
	} else {
		const { controls, inactive } = TBLib.rowDeletionState.get(row);
		for (const control of controls) control.disabled = false;
		for (const element of inactive) element.inert = false;
		TBLib.rowDeletionState.delete(row);
		row.classList.remove('expandable-row-deleted');
		if (expandable && !next.length && !TBLib.allInputsEmpty(jqRow)) TBLib.expandTable(table);
		TBLib.updateDeleteCheckbox(jqRow);
	}
}

/**
 * Remove a row that held no data from the server, moving focus to a neighbouring delete checkbox.
 * @see docs/docs/developer/reference/expandable-forms.md
 */
TBLib.removeNewRow = function(row)
{
	const jqRow = $(row);
	const table = row.closest('table');
	const target = [jqRow.nextAll(TBLib.activeRowSelector).first(), jqRow.prevAll(TBLib.activeRowSelector).first()]
		.map(other => other.children('.expandable-delete-cell').children('input.delete-row:enabled')[0])
		.find(Boolean);
	jqRow.remove();
	if (target) {
		target.focus();
	} else {
		// Focusing a field could expand the table, so keep focus on the table itself.
		table.tabIndex = -1;
		table.focus();
	}
}

TBLib.expandTable = function(table, insertAfter)
{
	var jqTable = $(table);
	const selection = jqTable.data('expandable-selection');
	if (selection) {
		TBLib.insertExpandableRow(jqTable, $(selection.blankRow.cloneNode(true)), insertAfter);
		return;
	}
	var rows = jqTable.find('tbody:first').children(TBLib.activeRowSelector);
	var originalRow = $(insertAfter || rows.get(rows.length - 1));
	var index = originalRow.data('expandable-index');
	// A row's index is not its current position after removal or reordering.
	var nextIndex = jqTable.data('expandable-next-index');
	jqTable.data('expandable-next-index', nextIndex + 1);
	var newRow = originalRow.clone(true, true).data('expandable-index', nextIndex);
	newRow.find('tr.expandable-row-deleted, input.delete-row[name]').remove();
	var newRowInputs = newRow.find('input, textarea, select');
	var incrementNames = !$(table).hasClass('no-name-increment');
	newRowInputs.each(function() {
		if (!this.name) return;
		// clear fields in the new row, except those inside a 'preserve-value' container
		if ($(this).parents('.preserve-value').length == 0 && !$(this).hasClass('preserve-value')) {
			if (this.type == 'checkbox') {
				this.checked = false;
			} else if (this.type != 'radio') {
				this.value = '';
			}
		} else {
			var correspondingElt = document.getElementsByName(this.name)[0];
			if (correspondingElt) {
				this.value = correspondingElt.value;
			}
		}
		if ($(this).hasClass('bubble-option-classes')) this.change();
		if (incrementNames) {
			this.name = this.name.replace('_'+index+'_', '_'+nextIndex+'_');
		}
		if (/(?:^index|_ranking)\[\]$/.test(this.name)) this.value = nextIndex; // Identify the row even after reordering.
		if (this.type == 'radio' && this.value == index) this.value = nextIndex;
	});
	TBLib.insertExpandableRow(jqTable, newRow, insertAfter);
}

TBLib.insertExpandableRow = function(table, row, insertAfter)
{
	// Delete controls and protection belong to the source record, not the new entry.
	row.find('input.delete-row').remove();
	row.find('[data-expandable-delete-protected]').removeAttr('data-expandable-delete-protected');
	if (insertAfter) $(insertAfter).after(row);
	else table.find('tbody:first').append(row);
	row.find('tr').addBack().each(function() {
		TBLib.newRows.add(this);
		TBLib.updateDeleteCheckbox($(this));
	});
}

TBLib.handleTableExpansion = function()
{
	if (this.classList.contains('delete-row') || this.closest('.expandable-row-deleted')) return;
	var table = $(this).closest('table.expandable');
	if (table.data('expandable-selection')) return;
	var lastRow = table.find('tbody:first').children(TBLib.activeRowSelector).last();
	if (!lastRow.length) return;
	var enteringLastRow = (this.tagName == 'INPUT' || this.tagName == 'SELECT') && lastRow.get(0).contains(this);
	var previous = enteringLastRow && lastRow.prevAll(TBLib.activeRowSelector).first();
	if (!TBLib.allInputsEmpty(lastRow) || (previous && previous.length && !TBLib.allInputsEmpty(previous))) {
		TBLib.expandTable(table.get(0));
	}
}


TBLib.allInputsEmpty = function(JQElt)
{
	const table = JQElt.closest('table.expandable');
	const selection = table.data('expandable-selection');
	if (selection) return selection.isBlank(JQElt.find(selection.selector)[0]);
	const key = table.attr('data-expandable-key');
	if (key) return JQElt.find(key).toArray().every(control => control.value.trim() === '');
	var res = true;
	var x = JQElt.find('input, textarea').not('.expandable-row-deleted *');
	x.each(function() {
		if (0 == $(this).parents('.preserve-value').length) {
			if ((this.type != 'checkbox') && (this.type != 'radio') && (this.type != 'hidden') && (this.value != '')) {
				res = false;
				return;
			}
		}
	}).end();
	var y = JQElt.find('select').not('.expandable-row-deleted *');
	y.each(function() {
		if ((this.value != '') && (0 == $(this).parents('td.preserve-value').length)) {
			for (var j=0; j < this.options.length; j++) {
				if (this.options[j].value == '') {
					// it's not blank but it could have been blank
					res = false;
					return;
				}
			}
		}
	});
	if (x.length + y.length == 0) return false; // there are no empty inputs at all - don't expand
	return res;
}


TBLib.doTBLibValidation = true;
TBLib.cancelValidation = function()
{
	TBLib.doTBLibValidation = false;
}

/* Highlights the given input field to indicate it contains invalid input, printing 'msg' explanation of the problem below. */
TBLib.markErroredInput = function(input, msg) {
	let cg = $(input).closest('.control-group');

	if (!cg.length) {
		cg = $(input).parent().addClass('control-group'); // fallback: add to parent
	}
	cg.addClass('error');
	errblock = cg.find(`[id="err-${input.name}"]`);
	if (!errblock.length) {
		errblock = $(`<p class="error help-block" id="err-${input.name}"></p>`);
		$(input).parent().append(errblock);
	}
	errblock.text(msg);

	$(input).focus();
	// Only scroll if the element is outside the viewport
	const cgOffset = cg.offset();
	if (cgOffset) {
		const winTop = $(window).scrollTop();
		const winBottom = winTop + $(window).height();
		const cgTop = cgOffset.top;
		const cgBottom = cgTop + cg.outerHeight();

		if (cgTop < winTop || cgBottom > winBottom) {
			$('html, body').animate({
				scrollTop: Math.max(0, cgTop - 20)
			}, 300);
		}
	}
}

TBLib.clearErroredInput = function(input) {
	let cg = $(input).closest('.control-group');
	errblock = cg.find(`[id="err-${input.name}"]`);
	errblock.remove();
	cg.removeClass('error');
};

TBLib.handleFormSubmit = function()
{
	if (!TBLib.doTBLibValidation) {
		TBLib.doTBLibValidation = true;
		return false;
	}
	$('.control-group.error').removeClass('error');
	// Process compulsory inputs
	var compulsoryInputs = ($(this).find('input.compulsory, select.compulsory, textarea.compulsory'));
	for (var i=0; i < compulsoryInputs.size(); i++) {
		if ((compulsoryInputs.get(i).value == '') && (!compulsoryInputs.get(i).disabled)) {
			TBLib.markErroredInput(compulsoryInputs.get(i), 'This field is required');
			return false;
		}
	}
	var ok = true;
	$('.compulsory.multi-select').not('.expandable-row-deleted *').each(function() {
		if ($(this).find('input:checked').length==0) {
			TBLib.markErroredInput(this, 'This field is required');
			ok = false;
			return false;
		}
	})
	if (!ok) return false;

	// Check phone numbers are OK
	$(this).find('input.phone-number:enabled').each(function() {
		ok = TBLib.validatePhoneNumberInput.apply(this);
		return ok;
	});
	if (!ok) return false;

	$(this).find('input[type=password]:enabled').each(function() {
		if (this.name.substr(-1) == '1' && this.value != '') {
			var other = $('input[name='+this.name.substring(0,this.name.length-1)+'2]');
			if (other.length == 1) {
				if (other.get(0).value != this.value) {
					TBLib.markErroredInput(this, 'The passwords you have entered don\'t match - please re-enter');
					this.select();
					ok = false;
					return;
				}
			}
			var minLength = $(this).attr('data-minlength');
			if (minLength && (this.value.length < minLength)) {
				TBLib.markErroredInput(this, 'The password you entered is too short - it must be at least '+minLength+' characters');
				ok = false;
				return;
			}
			var num_nums = 0;
			var num_letters = 0;
			for (var i=0; i < this.value.length; i++) {
				if (this.value[i].match(/[0-9]/)) num_nums++;
				if (this.value[i].match(/[A-Za-z]/)) num_letters++;
			}
			if (num_nums < 2 || num_letters < 2) {
				TBLib.markErroredInput(this, 'The password you entered is too simple - passwords must contain at least 2 letters and 2 numbers');
				ok = false;
			}
		}
	});
	if (!ok) return false;

	// Check regexps
	$(this).find('input[regex]:enabled').each(function () {
		ok = TBLib.validateRegexInput.apply(this);
		return ok;
	});
	if (!ok) return false;

	$(this).find('input.bible-ref:enabled').each(function() {
		ok = TBLib.validateBibleRefInput.apply(this);
		return ok;
	});
	if (!ok) return false;

	$(this).find('input.day-box:enabled').each(function() {
		ok = TBLib.validateDayBoxInput.apply(this); // validates value is an int, 1-31, or blank.
		if (ok && (this.value == '') && $(this).siblings('select').val() != '') {
			var req = $(this).siblings('.optional-year').length ? 'day and month' : 'day, month and year';
			TBLib.markErroredInput(this, `Date field is incomplete. You must enter ${req} or leave it completely blank`);
			ok = false;
		}
		return ok;
	});
	if (!ok) return false;

	$(this).find('input.year-box:enabled').each(function() {
		ok = TBLib.validateYearBoxInput.apply(this);
		if (ok) {
			var myDayBox = $(this).siblings('.day-box');
			if ((this.value == '') && !$(this).hasClass('optional-year') && (myDayBox.val() != '')) {
				TBLib.markErroredInput(this, `Date field is incomplete. You must enter day, month and year or leave it completely blank`);
				ok = false;
			}
		}
		return ok;
	});
	if (!ok) return false;

	// For situations where there's a table column containing checkboxes and the user must tick at least one of them.
	// Mark up each cell as follows.
	// <td class="required-checkbox-col" data-error-message="You must select at least one XYZ">
	var rcc = $(this).find('td.required-checkbox-col').not('.expandable-row-deleted *');
	if (rcc.length) {
		var checkedBoxes = rcc.find('input[type=checkbox]:checked');
		if (!checkedBoxes.length) {
			// Note: can't use TBLib.markErroredInput here, as it highlights all the rows, and can't highlight the problematic column.
			var msg = "You must select one checkbox in this column";
			if (rcc.attr('data-error-message')) msg = rcc.attr('data-error-message');
			alert(msg);
			rcc.find('input[type=checkbox]').get(0).focus();
			ok = false;
			return false;
		}
	}

	// For when there are a set of labels that must not be duplicated, e.g. Age Brackets on the general config page.
	// Mark up the parent <tbody> of the labels as follows.
	//   <tbody class="required-noduplicates" data-noduplicates-fieldkey="age_bracket">
	// where 'data-fieldkey' is the prefix that the set of labels. E.g. 'age_bracket' for fields 'age_bracket_1_label', 'age_bracket_2_label' etc.

	$(this).find('.required-noduplicates').each(function () {
		var fieldkey = $(this).data("noduplicates-fieldkey");
		// Loop through the rows, and break if we see the same label twice
		labelids = {};
		$(this).children(TBLib.activeRowSelector).each(function () {
			// each tr will have '$fieldkey_1_id' and '$fieldkey_1_label'
			var idField = $(this).find(`td input[name^="${fieldkey}_"][name$="_id"]`);
			var labelField = $(this).find(`td input[name^="${fieldkey}_"][name$="_label"]`);
			if (!idField.val() && labelField.val() == '') return true; // ignore new, blank labels, because the backend ignores them too
			if (labelids[labelField.val()]) {
				TBLib.markErroredInput(labelField, `Duplicate label '${labelField.val()}'`);
				ok = false;
				return false;
			} else {
				labelids[labelField.val()] = idField; // remember seen label
			}
		});
	});
	if (!ok) return false;

	if ($(this).hasClass('disable-submit-buttons')) {
		$(this).find('input[type=submit]').attr('disabled', 'disabled');
	}

	return true;
}


TBLib.handleSelectAllClick = function()
{
	$(this).parents('table:first').find('input[type=checkbox]').attr('checked', this.checked);
}

TBLib.handleBitmaskBoxClick = function()
{
	this.value = parseInt(this.value, 10);
	var boxes = document.getElementsByName(this.name);
	for (i=0; i < boxes.length; i++) {
		ov = parseInt(boxes[i].value, 10);
		if (this.checked && (ov < this.value) && ((ov & this.value) != 0)) {
			// check a parent
			boxes[i].checked = true;
		} else if ((!this.checked) && (ov > this.value) && ((ov & this.value) != 0)) {
			// uncheck a child
			boxes[i].checked = false;
		}
	}
}

/******************************************/

function getKeyCode(e)
{
	if (!e) e = window.event;
	return e.which ? e.which : e.keyCode;
}
function bam(x)
{
	var msg = '';
	for (i in x) {
		try {
			if (typeof x[i] != 'function') {
				msg += i + ' => ' + x[i] + "\n";
			}
		} catch (e) {}
	}
	alert(msg);
}

function tblog(x)
{
	var logBox = document.getElementById('tblib-log-box');
	if (logBox == null) {
		logBox = document.createElement('textarea');
		logBox.rows = 5;
		logBox.cols = 50;
		logBox.id = 'tblib-log-box';
		document.body.appendChild(logBox);
	}
	logBox.value += "\n"+x;
}

/************************************
 *  Extensions to built in types
 *************************************/

String.prototype.trim = function() {
	return this.replace(/^\s+|\s+$/g,"");
}
String.prototype.ltrim = function() {
	return this.replace(/^\s+/,"");
}
String.prototype.rtrim = function() {
	return this.replace(/\s+$/,"");
}

// Thanks to http://www.go4expert.com/forums/showthread.php?t=606
Array.prototype.contains = function(element)
{
	for (var i = 0; i < this.length; i++)
	{
		if (this[i] == element) {
			return true;
		}
	}
	return false;
};

TBLib.anchorBottom = function(exp, isOnResize) {
	var elts = $(exp);
	elts.css('overflow-y', 'auto');
	elts.height(1);
	var totalBodyHeight = $('body').height();
	var margin = 20;
	elts.each(function() {
		var $t = $(this);
		var padding = parseInt($t.css('padding-top'), 10) +  parseInt($t.css('padding-bottom'), 10);
		var newHeight = totalBodyHeight - $t.position().top - margin - padding;
		newHeight = Math.max(newHeight, 100);
		$t.height(newHeight);
	});
	if (!isOnResize) {
		$(window).resize(function() { TBLib.anchorBottom(exp, true); });
	}
}

TBLib.downloadText = function(content, filename) {
	content = btoa(encodeURIComponent(content).replace(/%([0-9A-F]{2})/g, function(match, p1) {
        return String.fromCharCode('0x' + p1);
    }));
	var pom = document.createElement('a');
	pom.setAttribute('href', 'data:text/html;charset=utf-8;base64,' + content);
	pom.setAttribute('download', filename);
	pom.style.display = 'none';
	document.body.appendChild(pom);
	pom.click();
}

// open mailto links in a new window (eg for gmail), but close the new window if it's unused (eg outlook desktop)
TBLib.handleMailtoClick = function() {
	const ua = window.navigator.userAgent
	if (ua.includes('Safari') && !ua.includes('Chrome')) {
		// In Safari, opening a mailto link in a new window may raise an alert
		// "This website has been blocked from automatically composing an email."
		// Use the default mailto behaviour instead
		return
	}
	var windowRef = window.open(this.href, '_email');
	windowRef.focus();
	setTimeout(function(){
		try {
			if(!windowRef.document.hasFocus()) {
				windowRef.close();
			}
		} catch (e) {} // if it's naviated to gmail.com we don't have permission to close it, and that's ok
	}, 500);
	return false;
}

TBLib.copyTSV = function(table) {
	var h = '';
	for (let r of table.rows) {
		$(r).find('>td,>th').not('.no-print, .no-tsv').each(function() {
			h += this.innerText.replace("\n", " ").replace("\t", " ") + '\t';
		});
		h += "\n";
	}
	return navigator.clipboard.writeText(h);
}

TBLib.copyTable = function(table) {
	var h = '<table border="1" cellspacing="0" cellpadding="3">';
	for (let r of table.rows) {
		h += '<tr>';
		$(r).find('>td,>th').not('.no-print, .no-tsv').each(function() {
			h += "<td>"+this.innerText.replace("\n", " ").replace("\t", " ") + '</td>';
		});
		h += "</tr>";
	}
	h += '</table>';
	var type = "text/html";
    var blob = new Blob([h], { type });
    var data = [new ClipboardItem({ [type]: blob })];
    return navigator.clipboard.write(data);
}

TBLib.selectElementText = function(el) {
	win = window;
	var doc = win.document, sel, range;
	if (win.getSelection && doc.createRange) {
		sel = win.getSelection();
		range = doc.createRange();
		range.selectNodeContents(el);
		sel.removeAllRanges();
		sel.addRange(range);
	} else if (doc.body.createTextRange) {
		range = doc.body.createTextRange();
		range.moveToElementText(el);
		range.select();
	}
}
