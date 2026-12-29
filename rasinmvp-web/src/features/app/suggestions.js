const progress = {
  queued: 'Waiting for Rasin AI',
  running: 'Rasin AI is checking this purchase',
  retrying: 'Rasin AI is busy. A retry is scheduled.',
  delayed: 'Rasin AI is taking longer than usual',
  no_match: 'Rasin AI found no reliable match.',
  unavailable: 'AI suggestion unavailable',
  manual: 'Choose a category manually',
  unknown: 'No AI result on file',
};

export function suggestionLabel(state) {
  return progress[state] ?? 'No suggestion';
}

export function suggestionOriginLabel(suggestion) {
  if (suggestion?.source === 'ai') return 'AI suggestion';
  if (suggestion?.origin === 'saved_merchant') return 'Saved merchant';
  if (suggestion?.origin === 'built_in') return 'Built-in match';
  return 'Suggested category';
}

export function inProgress(state) {
  return ['queued', 'running', 'retrying', 'delayed'].includes(state);
}

export function pollSuggestions(query) {
  if (query.state.error) return false;
  return query.state.data?.data.some(row => inProgress(row.suggestion_state)) ? 5000 : false;
}
