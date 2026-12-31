<script
      src="assets/vendor/jquery.min.js"
      type="text/javascript"
    ></script>
<script
      src="assets/vendor/webflow.js"
      type="text/javascript"
    ></script>
<script src="assets/js/paila-auth-guard.js?v=20261221" type="text/javascript"></script>
<script src="assets/js/paila-toast.js?v=20261231e" type="text/javascript"></script>
<script src="assets/js/paila-shop.js?v=20261221" type="text/javascript"></script>
<script src="assets/js/paila-location.js?v=20261231e" type="text/javascript"></script>
<script>
      (function () {
        var desktopQuery = window.matchMedia("(min-width: 992px)");
        var searchWrap = document.querySelector(".navbar-logo-left .search");
        var navLabelsToHide = new Set(["Deals", "What's New", "Delivery"]);
        var searchInput = document.querySelector("#search-input");
        var panel = document.getElementById("paila-search-panel");
        var panelInner = document.getElementById("paila-search-panel-inner");
        var mobileOverlay = document.getElementById("paila-mobile-search-overlay");
        var mobileSearchInput = document.getElementById("paila-mobile-search-input");
        var mobileSearchForm = document.getElementById("paila-mobile-search-form");
        var mobileSearchResults = document.getElementById("paila-mobile-search-results");
        var mobileSearchHistory = document.getElementById("paila-mobile-search-history");
        var mobileSearchChips = document.getElementById("paila-mobile-search-chips");
        var mobileSearchClear = document.getElementById("paila-mobile-search-clear");
        var mobileSearchBack = document.getElementById("paila-mobile-search-back");
        var mobileQuery = window.matchMedia("(max-width: 991px)");
        var mobileSuggestions = [
          "Furniture",
          "Hand Bag",
          "Shoe",
          "Headphone",
          "Laptop",
          "Book",
          "Deals",
          "Trending",
        ];
        var mobileHistoryKey = "paila-search-history";
        var panelRoot = document.querySelector(
          ".navbar-logo-left .navbar-logo-left-container .container.overflow-visible"
        );
        var products = null;

        if (!searchWrap) {
          return;
        }

        function normalizeText(value) {
          return String(value || "")
            .toLowerCase()
            .replace(/\s+/g, " ")
            .trim();
        }

        function escapeHtml(value) {
          return String(value || "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/\"/g, "&quot;")
            .replace(/'/g, "&#39;");
        }

        function buildStarsHtml(starCount) {
          var filled = Math.max(0, Math.min(5, Number(starCount) || 0));
          var result = "";
          for (var i = 0; i < filled; i++) result += "&#9733;";
          for (var j = filled; j < 5; j++) result += "&#9734;";
          return result;
        }

        function getProducts() {
          if (!products) {
            products = collectProducts();
          }
          return products;
        }

        function buildDesktopResultsMarkup(query) {
          var normalizedQuery = normalizeText(query);
          var matches = getProducts()
            .filter(function (product) {
              return normalizeText(product.title).indexOf(normalizedQuery) !== -1;
            })
            .slice(0, 8);

          if (normalizedQuery && matches.length === 0) {
            return {
              html:
                '<div class="paila-search-results">' +
                '<div class="paila-search-empty">No products found.</div>' +
                "</div>",
              count: 0,
            };
          }

          if (!normalizedQuery) {
            return { html: "", count: 0 };
          }

          return {
            html:
              '<div class="paila-search-results">' +
              matches
                .map(function (product) {
                  var img = product.img
                    ? '<img src="' + escapeHtml(product.img) + '" alt="" />'
                    : "";
                  var title = escapeHtml(product.title);
                  var price = product.price ? escapeHtml(product.price) : "";
                  var rating = product.rating ? escapeHtml(product.rating) : "";
                  var stars = buildStarsHtml(product.stars);

                  return (
                    '<button type="button" class="paila-search-result" role="option" data-title="' +
                    title +
                    '"' +
                    (product.url
                      ? ' data-url="' + escapeHtml(product.url) + '"'
                      : "") +
                    ">" +
                    '<span class="paila-search-left">' +
                    '<span class="paila-search-thumb">' +
                    img +
                    "</span>" +
                    '<span class="paila-search-title">' +
                    title +
                    "</span>" +
                    "</span>" +
                    '<span class="paila-search-mid">' +
                    '<span class="paila-search-stars" aria-hidden="true">' +
                    stars +
                    "</span>" +
                    (rating
                      ? '<span class="paila-search-rating-count">' + rating + "</span>"
                      : "") +
                    "</span>" +
                    '<span class="paila-search-price">' +
                    price +
                    "</span>" +
                    "</button>"
                  );
                })
                .join("") +
              "</div>",
            count: matches.length,
          };
        }

        function getSearchHistory() {
          try {
            var raw = window.localStorage.getItem(mobileHistoryKey);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.slice(0, 6) : [];
          } catch (error) {
            return [];
          }
        }

        // Signed-in customers get their history on any device; guests keep it in this browser.
        fetch("user/api-prefs.php").then(function (r) { return r.ok ? r.json() : null; }).then(function (j) { if (j && j.history) window.localStorage.setItem(mobileHistoryKey, JSON.stringify(j.history)); }).catch(function () {});

        function setSearchHistory(history) {
          try {
            window.localStorage.setItem(
              mobileHistoryKey,
              JSON.stringify(history.slice(0, 6))
            );
          } catch (error) {}
          fetch("user/api-prefs.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ history: history.slice(0, 6) }) }).catch(function () {});
        }

        function pushSearchHistory(value) {
          var query = normalizeText(value);
          if (!query) return;

          var history = getSearchHistory().filter(function (entry) {
            return normalizeText(entry) !== query;
          });

          history.unshift(value.trim());
          setSearchHistory(history);
        }

        function renderMobileSuggestions() {
          if (!mobileSearchChips) return;

          mobileSearchChips.innerHTML = mobileSuggestions
            .map(function (item) {
              return (
                '<button type="button" class="paila-mobile-chip" data-query="' +
                escapeHtml(item) +
                '">' +
                escapeHtml(item) +
                "</button>"
              );
            })
            .join("");
        }

        function renderMobileHistory() {
          if (!mobileSearchHistory) return;

          var history = getSearchHistory();
          if (!history.length) {
            mobileSearchHistory.innerHTML =
              '<div class="paila-mobile-empty">No recent searches yet.</div>';
            return;
          }

          mobileSearchHistory.innerHTML = history
            .map(function (item) {
              return (
                '<div class="paila-mobile-history-item" data-query="' +
                escapeHtml(item) +
                '">' +
                '<span class="paila-mobile-history-icon" aria-hidden="true">&#9675;</span>' +
                '<span class="paila-mobile-history-label">' +
                escapeHtml(item) +
                "</span>" +
                '<button type="button" class="paila-mobile-history-remove" aria-label="Remove">' +
                "&times;" +
                "</button>" +
                "</div>"
              );
            })
            .join("");
        }

        function buildMobileResultsMarkup(query) {
          var normalizedQuery = normalizeText(query);
          if (!normalizedQuery) {
            return "";
          }

          var matches = getProducts()
            .filter(function (product) {
              return normalizeText(product.title).indexOf(normalizedQuery) !== -1;
            })
            .slice(0, 8);

          if (!matches.length) {
            return '<div class="paila-mobile-empty">No products found.</div>';
          }

          return matches
            .map(function (product) {
              var img = product.img
                ? '<img src="' + escapeHtml(product.img) + '" alt="" />'
                : "";
              var title = escapeHtml(product.title);
              var price = product.price ? escapeHtml(product.price) : "";
              var rating = product.rating ? escapeHtml(product.rating) : "";

              return (
                '<button type="button" class="paila-mobile-result" data-title="' +
                title +
                '"' +
                (product.url ? ' data-url="' + escapeHtml(product.url) + '"' : "") +
                ">" +
                '<span class="paila-mobile-result-left">' +
                '<span class="paila-mobile-result-thumb">' +
                img +
                "</span>" +
                '<span class="paila-mobile-result-meta">' +
                '<span class="paila-mobile-result-title">' +
                title +
                "</span>" +
                (rating
                  ? '<span class="paila-mobile-result-rating">' + rating + "</span>"
                  : "") +
                "</span>" +
                "</span>" +
                '<span class="paila-mobile-result-price">' +
                price +
                "</span>" +
                "</button>"
              );
            })
            .join("");
        }

        function renderMobileSearch(query) {
          if (!mobileOverlay || !mobileSearchResults) return;

          var normalizedQuery = normalizeText(query);
          renderMobileSuggestions();
          renderMobileHistory();

          if (!normalizedQuery) {
            mobileSearchResults.innerHTML = "";
            return;
          }

          mobileSearchResults.innerHTML = buildMobileResultsMarkup(normalizedQuery);
        }

        function openMobileSearch(query) {
          if (!mobileOverlay) return;

          mobileOverlay.classList.add("is-open");
          mobileOverlay.setAttribute("aria-hidden", "false");
          document.body.style.overflow = "hidden";
          if (mobileSearchInput) {
            mobileSearchInput.value = query || "";
          }
          renderMobileSearch(query || "");
          window.setTimeout(function () {
            if (mobileSearchInput) mobileSearchInput.focus();
          }, 0);
        }

        function closeMobileSearch() {
          if (!mobileOverlay) return;

          mobileOverlay.classList.remove("is-open");
          mobileOverlay.setAttribute("aria-hidden", "true");
          document.body.style.overflow = "";
        }

        function collectProducts() {
          var seen = new Map();
          var cards = Array.prototype.slice.call(
            document.querySelectorAll(".product-single-item")
          );

          cards.forEach(function (card) {
            var titleEl = card.querySelector(".product-title");
            var priceEl = card.querySelector(".product-price");
            var imgEl =
              card.querySelector("img.deal-image") || card.querySelector("img");
            var ratingEl = card.querySelector(".total-rating");
            var starCount = card.querySelectorAll(".product-star").length;
            var url = card.getAttribute("data-paila-url") || "";

            var title = titleEl ? titleEl.textContent.trim() : "";
            if (!title) return;

            var key = normalizeText(title);
            if (seen.has(key)) return;

            seen.set(key, {
              title: title,
              price: priceEl ? priceEl.textContent.trim() : "",
              img: imgEl ? imgEl.getAttribute("src") : "",
              rating: ratingEl ? ratingEl.textContent.trim() : "",
              stars: starCount,
              url: url,
            });
          });

          var values = Array.from(seen.values());
          if (values.length) return values;

          // Fallback so search still works on pages without product cards.
          return [
            {
              title: "AirPods Max",
              price: "$549.00",
              img: "assets/images/products/electronics/airpod-max.png",
              rating: "(121)",
              stars: 5,
              url: "product-detail.php",
            },
          ];
        }

        function getDealsLink() {
          var anchored = document.querySelector(
            '.navbar-logo-left .nav-link[data-paila-search-anchor="deals"]'
          );
          if (anchored) return anchored;

          return Array.prototype.find.call(
            document.querySelectorAll(".navbar-logo-left .nav-link"),
            function (link) {
              return link.textContent.trim() === "Deals";
            }
          );
        }

        function getDealsAnchorLeft(dealsLink) {
          try {
            var walker = document.createTreeWalker(
              dealsLink,
              NodeFilter.SHOW_TEXT,
              {
                acceptNode: function (node) {
                  return node.nodeValue && node.nodeValue.trim()
                    ? NodeFilter.FILTER_ACCEPT
                    : NodeFilter.FILTER_REJECT;
                },
              }
            );

            var textNode = walker.nextNode();
            if (!textNode || !textNode.nodeValue) {
              return dealsLink.getBoundingClientRect().left;
            }

            var nodeValue = textNode.nodeValue;
            var indexOfA = nodeValue.toLowerCase().indexOf("a");
            if (indexOfA < 0) {
              return dealsLink.getBoundingClientRect().left;
            }

            var range = document.createRange();
            range.setStart(textNode, indexOfA);
            range.setEnd(textNode, Math.min(indexOfA + 1, nodeValue.length));

            var rect = range.getBoundingClientRect();
            if (!rect || !isFinite(rect.left) || rect.left === 0) {
              return dealsLink.getBoundingClientRect().left;
            }

            return rect.left;
          } catch (error) {
            return dealsLink.getBoundingClientRect().left;
          }
        }

        function getNavLinksToHide() {
          var explicit = Array.prototype.slice.call(
            document.querySelectorAll(
              ".navbar-logo-left ul.nav-menu-two .nav-link[data-paila-hide-on-search]"
            )
          );

          if (explicit.length) return explicit;

          return Array.prototype.filter.call(
            document.querySelectorAll(".navbar-logo-left ul.nav-menu-two .nav-link"),
            function (link) {
              return navLabelsToHide.has(link.textContent.trim());
            }
          );
        }

        function setNavLinksHidden(hidden) {
          getNavLinksToHide().forEach(function (link) {
            var item = link.closest("li") || link;
            item.classList.toggle("paila-nav-hidden", hidden);

            if (hidden) {
              link.setAttribute("aria-hidden", "true");
              link.dataset.pailaTabindex = link.getAttribute("tabindex") || "";
              link.setAttribute("tabindex", "-1");
              return;
            }

            link.removeAttribute("aria-hidden");

            if ("pailaTabindex" in link.dataset) {
              var previousTabindex = link.dataset.pailaTabindex;
              if (previousTabindex === "") {
                link.removeAttribute("tabindex");
              } else {
                link.setAttribute("tabindex", previousTabindex);
              }
              delete link.dataset.pailaTabindex;
            } else {
              link.removeAttribute("tabindex");
            }
          });
        }

        function updateExpandedWidth() {
          var dealsLink = getDealsLink();

          if (!desktopQuery.matches || !dealsLink) {
            searchWrap.style.setProperty("--paila-search-expanded-width", "320px");
            positionPanel();
            return;
          }

          var searchRect = searchWrap.getBoundingClientRect();
          // Expand left up to the "a" in Deals so the bar doesn't feel too long.
          var dealsAnchorLeft = getDealsAnchorLeft(dealsLink);
          var expandedWidth = Math.ceil(searchRect.right - dealsAnchorLeft);

          searchWrap.style.setProperty(
            "--paila-search-expanded-width",
            expandedWidth + "px"
          );

          positionPanel();
        }

        function getExpandedWidthPx() {
          try {
            var raw = getComputedStyle(searchWrap).getPropertyValue(
              "--paila-search-expanded-width"
            );
            var value = parseFloat(raw);
            return isFinite(value) ? value : 320;
          } catch (error) {
            return 320;
          }
        }

        function positionPanel() {
          if (!panel || !panelRoot) return;

          if (!desktopQuery.matches) {
            var mobileRect = panelRoot.getBoundingClientRect();
            panel.style.left = Math.round(mobileRect.left) + "px";
            panel.style.width = Math.round(mobileRect.width) + "px";
            return;
          }

          var rootRect = panelRoot.getBoundingClientRect();
          var searchRect = searchWrap.getBoundingClientRect();
          var expandedWidth = getExpandedWidthPx();
          var left = Math.round(searchRect.right - expandedWidth - rootRect.left);

          panel.style.left = left + "px";
          panel.style.width = Math.round(expandedWidth) + "px";
        }

        function openPanel() {
          if (!panel) return;
          panel.classList.add("is-open");
          panel.setAttribute("aria-hidden", "false");
        }

        function closePanel() {
          if (!panel) return;
          panel.classList.remove("is-open");
          panel.setAttribute("aria-hidden", "true");
        }

        function getCategoryDropdownSource() {
          return document.querySelector(".navbar-logo-left .navmenu-dropdown");
        }

        function renderCategories() {
          if (!panelInner) return;
          var dropdown = getCategoryDropdownSource();
          var titleEl = dropdown ? dropdown.querySelector(".mega-menu-title") : null;
          var listEl = dropdown
            ? dropdown.querySelector(".navmenu-dropdown-section-list")
            : null;
          var title = titleEl ? titleEl.textContent.trim() : "Popular Categories";

          if (!desktopQuery.matches || !listEl) {
            panelInner.innerHTML =
              '<div class="paila-search-results">' +
              '<div class="paila-search-empty">Start typing to search products.</div>' +
              "</div>";
            openPanel();
            return;
          }

          panelInner.innerHTML =
            '<div class="paila-search-categories">' +
            '<div class="mega-menu-title">' +
            escapeHtml(title) +
            "</div>" +
            listEl.outerHTML +
            "</div>";

          openPanel();
        }

        function renderResults(query) {
          if (!panelInner) return;

          if (!products) {
            products = collectProducts();
          }

          var normalizedQuery = normalizeText(query);
          if (!normalizedQuery) {
            renderCategories();
            return;
          }

          var results = buildDesktopResultsMarkup(query);
          if (!results.html) {
            closePanel();
            return;
          }

          panelInner.innerHTML = results.html;

          openPanel();
        }

        function openPanelForQuery(query) {
          if (mobileQuery.matches) {
            openMobileSearch(query);
            return;
          }

          expandSearch();
          positionPanel();
          renderResults(query);
          if (searchInput && searchInput.value !== query) {
            searchInput.value = query;
          }
        }

        function expandSearch() {
          if (!desktopQuery.matches) {
            return;
          }

          if (window.PailaLocation) window.PailaLocation.closePanel();
          updateExpandedWidth();
          searchWrap.classList.add("search-expanded");
          setNavLinksHidden(true);
        }

        function collapseSearch() {
          if (!searchWrap.classList.contains("search-expanded")) return; // nothing to collapse — avoid a pointless nav reflow
          searchWrap.classList.remove("search-expanded");
          setNavLinksHidden(false);
          closePanel();
        }

        window.PailaSearch = { collapse: collapseSearch };

        var searchForm = searchWrap.querySelector("form");
        if (searchForm) {
          searchForm.addEventListener("submit", function (event) {
            event.preventDefault();
            openPanelForQuery(searchInput ? searchInput.value : "");
          });
        }

        searchWrap.addEventListener("focusin", function () {
          openPanelForQuery(searchInput ? searchInput.value : "");
        });

        searchWrap.addEventListener("mousedown", function () {
          openPanelForQuery(searchInput ? searchInput.value : "");
        });

        searchWrap.addEventListener("click", function () {
          openPanelForQuery(searchInput ? searchInput.value : "");
        });

        searchWrap.addEventListener("focusout", function () {
          window.setTimeout(function () {
            var active = document.activeElement;
            if (
              !searchWrap.contains(active) &&
              (!panel || !panel.contains(active))
            ) {
              collapseSearch();
            }
          }, 0);
        });

        if (panel) {
          panel.addEventListener("focusout", function () {
            window.setTimeout(function () {
              var active = document.activeElement;
              if (
                !searchWrap.contains(active) &&
                (!panel || !panel.contains(active))
              ) {
                collapseSearch();
              }
            }, 0);
          });
        }

        document.addEventListener("click", function (event) {
          if (
            !searchWrap.contains(event.target) &&
            !event.target.closest(".nav-search-button") &&
            (!panel || !panel.contains(event.target))
          ) {
            collapseSearch();
          }
        });

        window.addEventListener("resize", function () {
          updateExpandedWidth();
          if (!desktopQuery.matches) {
            collapseSearch();
          }
          if (!mobileQuery.matches) {
            closeMobileSearch();
          }
        });

        if (searchInput) {
          searchInput.addEventListener("input", function () {
            if (mobileQuery.matches) return;
            openPanelForQuery(searchInput.value);
          });

          searchInput.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
              closePanel();
              collapseSearch();
              searchInput.blur();
            }
          });
        }

        var navSearchButton = document.querySelector(".nav-search-button");
        if (navSearchButton) {
          navSearchButton.addEventListener("click", function (event) {
            event.preventDefault();
            event.stopPropagation();
            var currentValue = searchInput ? searchInput.value : "";
            if (mobileQuery.matches) {
              openMobileSearch(currentValue);
              return;
            }
            openPanelForQuery(currentValue);
            if (searchInput) searchInput.focus();
          });
        }

        if (mobileSearchInput) {
          mobileSearchInput.addEventListener("input", function () {
            renderMobileSearch(mobileSearchInput.value);
          });

          mobileSearchInput.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
              closeMobileSearch();
            }
          });
        }

        if (mobileSearchForm) {
          mobileSearchForm.addEventListener("submit", function (event) {
            event.preventDefault();
            if (!mobileSearchInput) return;
            pushSearchHistory(mobileSearchInput.value);
            renderMobileSearch(mobileSearchInput.value);
          });
        }

        if (mobileSearchBack) {
          mobileSearchBack.addEventListener("click", function () {
            closeMobileSearch();
          });
        }

        if (mobileSearchClear) {
          mobileSearchClear.addEventListener("click", function () {
            setSearchHistory([]);
            renderMobileHistory();
          });
        }

        if (mobileSearchChips) {
          mobileSearchChips.addEventListener("click", function (event) {
            var button = event.target && event.target.closest
              ? event.target.closest(".paila-mobile-chip")
              : null;
            if (!button || !mobileSearchInput) return;

            var query = button.getAttribute("data-query") || "";
            mobileSearchInput.value = query;
            renderMobileSearch(query);
            pushSearchHistory(query);
          });
        }

        if (mobileSearchHistory) {
          mobileSearchHistory.addEventListener("click", function (event) {
            var item = event.target && event.target.closest
              ? event.target.closest(".paila-mobile-history-item")
              : null;
            var remove = event.target && event.target.closest
              ? event.target.closest(".paila-mobile-history-remove")
              : null;

            if (!item) return;

            var query = item.getAttribute("data-query") || "";
            if (remove) {
              var history = getSearchHistory().filter(function (entry) {
                return normalizeText(entry) !== normalizeText(query);
              });
              setSearchHistory(history);
              renderMobileHistory();
              return;
            }

            if (mobileSearchInput) {
              mobileSearchInput.value = query;
              renderMobileSearch(query);
            }
          });
        }

        if (panelInner && searchInput) {
          panelInner.addEventListener("click", function (event) {
            var target = event.target;
            var button = target && target.closest
              ? target.closest(".paila-search-result")
              : null;
            var categoryLink = target && target.closest
              ? target.closest(".navmenu-dropdown-section-link")
              : null;

            if (button) {
              event.stopPropagation();
              var title = button.getAttribute("data-title") || "";
              var url = button.getAttribute("data-url") || "";
              if (url) {
                window.location.href = url;
                return;
              }
              if (title) {
                searchInput.value = title;
                renderResults(title);
                searchInput.focus();
              }
              return;
            }

            if (categoryLink) {
              event.preventDefault();
              event.stopPropagation();
              var heading = categoryLink.querySelector(
                ".navmenu-dropdown-section-link-heading"
              );
              var value = heading
                ? heading.textContent.trim()
                : categoryLink.textContent.trim();

              if (value) {
                searchInput.value = value;
                renderResults(value);
                searchInput.focus();
              }
            }
          });
        }

        if (mobileSearchResults) {
          mobileSearchResults.addEventListener("click", function (event) {
            var button = event.target && event.target.closest
              ? event.target.closest(".paila-mobile-result")
              : null;
            if (!button) return;

            var title = button.getAttribute("data-title") || "";
            var url = button.getAttribute("data-url") || "";
            if (title) {
              pushSearchHistory(title);
            }

            if (url) {
              window.location.href = url;
              return;
            }

            if (mobileSearchInput && title) {
              mobileSearchInput.value = title;
              renderMobileSearch(title);
            }
          });
        }

        renderMobileSuggestions();
        renderMobileHistory();

        updateExpandedWidth();
        setNavLinksHidden(false);
        closePanel();
        closeMobileSearch();
      })();
    </script>
<script>
    (function () {
      "use strict";

      /* ══════════════════════════════════════════════════════════
         1. CATEGORY DROPDOWN
         Provides reliable open/close regardless of whether
         webflow.js fully initialises the dropdown on localhost.
      ══════════════════════════════════════════════════════════ */
      function closeAllDropdowns() {
        document.querySelectorAll(".w-dropdown.w--open").forEach(function (dd) {
          dd.classList.remove("w--open");
          var list   = dd.querySelector(".w-dropdown-list");
          var toggle = dd.querySelector(".w-dropdown-toggle");
          if (list)   list.classList.remove("w--open");
          if (toggle) { toggle.classList.remove("w--open"); toggle.setAttribute("aria-expanded","false"); }
        });
      }

      function initDropdowns() {
        document.querySelectorAll(".w-dropdown").forEach(function (dd) {
          if (dd.dataset.pailaDD) return;
          dd.dataset.pailaDD = "1";

          var toggle = dd.querySelector(".w-dropdown-toggle");
          var list   = dd.querySelector(".w-dropdown-list");
          if (!toggle || !list) return;

          toggle.addEventListener("click", function (e) {
            e.stopPropagation();
            var wasOpen = dd.classList.contains("w--open");
            closeAllDropdowns();
            if (!wasOpen) {
              dd.classList.add("w--open");
              list.classList.add("w--open");
              toggle.classList.add("w--open");
              toggle.setAttribute("aria-expanded","true");
            }
          });
        });

        document.addEventListener("click", function (e) {
          if (!e.target.closest(".w-dropdown")) closeAllDropdowns();
        });

        document.addEventListener("keydown", function (e) {
          if (e.key === "Escape") closeAllDropdowns();
        });
      }

      /* ══════════════════════════════════════════════════════════
         2. HERO ENTRANCE ANIMATION
         Slides banner-stage-bg from 100 vw → 0, then animates
         the hero product images dropping in from above.
         Only fires if webflow IX2 hasn't already run.
      ══════════════════════════════════════════════════════════ */
      function getTransformStr(el) {
        return (el.style.transform || el.style.webkitTransform || "").toLowerCase();
      }

      function animateTo0(el, delay, duration) {
        duration = duration || 500;
        if (el.dataset.pailaEntrancePlayed === "true") return;
        el.dataset.pailaEntrancePlayed = "true";
        setTimeout(function () {
          /* Double-rAF: the transition property must be committed to the
             render tree in its OWN frame before the target transform is
             set, otherwise the browser can batch both writes into a single
             style recalc and skip the interpolation entirely — the exact
             cause of the "snap/lag" instead of a smooth slide. */
          requestAnimationFrame(function () {
            el.style.transition = "transform " + duration + "ms ease";
            el.style.webkitTransition = "-webkit-transform " + duration + "ms ease";
            requestAnimationFrame(function () {
              el.style.webkitTransform =
                "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
              el.style.transform =
                "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
              el.addEventListener("transitionend", function done(event) {
                if (event.propertyName !== "transform") return;
                el.style.willChange = "auto";
                el.removeEventListener("transitionend", done);
              });
            });
          });
        }, delay);
      }

      function restoreHero() {
        var bg = document.querySelector(".banner-stage-bg");
        if (!bg) return;
        if (bg.dataset.pailaEntrancePlayed === "true") return;
        var t = getTransformStr(bg);
        if (t.indexOf("100vw") === -1) return; /* already at rest */
        bg.dataset.pailaEntrancePlayed = "true";

        /* Clip the 100 vw slide-in so it doesn't overflow the page */
        var area = document.querySelector(".banner-area");
        if (area) area.style.overflow = "hidden";

        /* Exact timing below is pulled from this site's own compiled
           Webflow IX2 data ("Page Loading Animation", a-39): pure
           transform, no opacity, 500ms ease throughout, staggered only
           by these per-element delays (0 / 100 / 150 / 200ms). */
        requestAnimationFrame(function () {
          bg.style.willChange = "transform";
          bg.style.transition = "transform 500ms ease";
          bg.style.webkitTransition = "-webkit-transform 500ms ease";
          requestAnimationFrame(function () {
            bg.style.webkitTransform = "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
            bg.style.transform       = "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
            bg.addEventListener("transitionend", function done(event) {
              if (event.propertyName !== "transform") return;
              bg.style.willChange = "auto";
              bg.removeEventListener("transitionend", done);
            });
          });
        });

        var img1 = document.querySelector(".banner-product-image-one");
        var img2 = document.querySelector(".banner-product-image-two");
        var img3 = document.querySelector(".banner-product-image-three");
        var img4 = document.querySelector(".banner-product-image-four");
        [img1, img3, img4].forEach(function (el) { if (el) animateTo0(el, 100, 500); });
        if (img2) animateTo0(img2, 200, 500);

        var titles = document.querySelectorAll(".banner-title");
        if (titles[0]) animateTo0(titles[0], 0, 500);   // "Smart Shopping"
        if (titles[1]) animateTo0(titles[1], 150, 500); // "with Precise Delivery"

        var paragraph = document.querySelector(".banner-paragraph");
        if (paragraph) animateTo0(paragraph, 100, 500);

        /* .primary-button carries no baked-in inline offset (matches the
           reference export exactly), so Webflow applies its 50px start
           state purely at runtime. Do the same here before animating it. */
        var button = document.querySelector(".banner-button .primary-button");
        if (button) {
          button.style.transform = "translate3d(0,50px,0)";
          button.style.webkitTransform = "translate3d(0,50px,0)";
          animateTo0(button, 150, 500);
        }
      }

      /* ══════════════════════════════════════════════════════════
         3. SCROLL REVEAL (non-swiper elements)
         Uses IntersectionObserver to animate elements that still
         carry IX2 initial-state inline transforms when they enter
         the viewport.  Swiper slides are excluded because their
         transforms were cleared before Swiper initialised.
      ══════════════════════════════════════════════════════════ */
      function isInsideSwiper(el) {
        return !!el.closest(".swiper-container");
      }

      function isDedicatedEntranceSection(el) {
        return !!el.closest(".discount-banner-two");
      }

      function hasInitialTransform(el) {
        var t = getTransformStr(el);
        return (
          t.indexOf("200px")  !== -1 || t.indexOf("150px")  !== -1 ||
          t.indexOf("120px")  !== -1 || t.indexOf("100px")  !== -1 ||
          t.indexOf("50px")   !== -1 || t.indexOf("-100px") !== -1 ||
          t.indexOf("-120px") !== -1 || t.indexOf("-150px") !== -1 ||
          t.indexOf("scale3d(0") !== -1
        );
      }

      function restoreScrollAnimations() {
        if (!window.IntersectionObserver) {
          /* Fallback – reveal everything at once */
          document.querySelectorAll("[style*='translate3d'],[style*='scale3d(0']")
            .forEach(function (el) {
              if (!isInsideSwiper(el) && hasInitialTransform(el)) animateTo0(el, 0, 500);
            });
          return;
        }

        var observer = new IntersectionObserver(function (entries) {
          entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var el = entry.target;
            if (el.dataset.pailaRevealPlayed === "true") {
              observer.unobserve(el);
              return;
            }
            if (!hasInitialTransform(el)) { observer.unobserve(el); return; }

            /* Stagger siblings */
            var siblings = el.parentElement
              ? Array.prototype.slice.call(el.parentElement.children)
              : [];
            var idx = Math.max(0, siblings.indexOf(el));
            el.dataset.pailaRevealPlayed = "true";
            animateTo0(el, Math.min(idx * 70, 350), 580);
            observer.unobserve(el);
          });
        }, { threshold: 0.06, rootMargin: "0px 0px -20px 0px" });

        /* Observe all non-swiper elements with initial transforms */
        var candidates;
        try {
          candidates = document.querySelectorAll(
            "[style*='translate3d'],[style*='scale3d(0']"
          );
        } catch(e) { return; }

        Array.prototype.forEach.call(candidates, function (el) {
          /* paila-scroll-animations.js already claims this element via its
             own IntersectionObserver + CSS class (.paila-scroll-reveal) —
             letting both systems animate the same element was the cause
             of the scroll flicker: two observers, different thresholds,
             fighting over the same inline transform/opacity. */
          if (el.classList.contains("paila-scroll-reveal") || el.dataset.pailaRevealPlayed === "true") return;
          if (!isInsideSwiper(el) && !isDedicatedEntranceSection(el) && hasInitialTransform(el)) {
            observer.observe(el);
          }
        });
      }

      /* ══════════════════════════════════════════════════════════
         4. HOVER EFFECTS  (CSS handles most; JS adds dynamic ones)
      ══════════════════════════════════════════════════════════ */
      function restoreHoverEffects() {
        /* Navbar link hover */
        document.querySelectorAll(".nav-link,.w-nav-link").forEach(function (el) {
          el.style.transition = "color 0.2s ease, opacity 0.2s ease";
        });

        /* Wishlist click handling (toggle + persistence + pulse) lives in
           assets/js/paila-shop.js as one delegated listener — binding
           per-element here on every restoreHoverEffects() call (fired at
           multiple timeouts + on resize) was stacking duplicate listeners. */
      }

      /* ══════════════════════════════════════════════════════════
         5. STICKY NAVBAR
         Adds paila-nav-sticky class when page scrolls past navbar
      ══════════════════════════════════════════════════════════ */
      function initStickyNavbar() {
        var nav = document.querySelector(".navbar-logo-left.w-nav");
        if (!nav) return;
        var navH = nav.offsetHeight || 80;

        function onScroll() {
          if (window.scrollY > navH) {
            nav.classList.add("paila-nav-sticky");
          } else {
            nav.classList.remove("paila-nav-sticky");
          }
        }
        window.addEventListener("scroll", onScroll, { passive: true });
        onScroll();
      }

      /* ══════════════════════════════════════════════════════════
         MAIN INIT
      ══════════════════════════════════════════════════════════ */
      function init() {
        initDropdowns();

        var ix2Fired = document.documentElement.classList.contains("w-mod-ix");

        if (!ix2Fired) {
          /* Wait for webfonts before animating the hero text: webfont.js
             loads Poppins/Inter asynchronously and typically finishes
             well after window.load, so starting the slide-in immediately
             meant the heading font-swapped (fallback → Poppins) MID
             animation — a sudden reflow/resize that reads exactly as a
             stutter, not a timing/easing problem. Bounded so a slow or
             failed font load can't hang the animation indefinitely. */
          if (document.fonts && document.fonts.ready) {
            var heroFontTimeout = setTimeout(restoreHero, 600);
            document.fonts.ready.then(function () {
              clearTimeout(heroFontTimeout);
              restoreHero();
            });
          } else {
            restoreHero();
          }
          restoreScrollAnimations();
        } else {
          /* IX2 fired but scroll reveals for non-hero elements
             still benefit from the fallback */
          restoreScrollAnimations();
        }

        restoreHoverEffects();
        initStickyNavbar();

        /* Re-run scroll fallback after short delay in case IX2 was
           still mid-run when we checked */
        setTimeout(restoreScrollAnimations, 900);
      }

      if (document.readyState === "complete") {
        setTimeout(init, 60);
      } else {
        window.addEventListener("load", function () { setTimeout(init, 60); });
      }

    })();

    </script>
<script src="assets/js/paila-customer-shell.js?v=20261221"></script>
